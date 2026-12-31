<?php

namespace App\Services;

use App\Events\ApplicantLifecycleChanged;
use App\Models\FormulirSpmb;
use App\Models\Pengguna;
use App\Models\Peserta;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

class FormulirSpmbService
{
    /** @return string[] */
    public static function ukuranSeragam(): array
    {
        return ['S', 'M', 'L', 'XL', 'XXL', 'XXXL'];
    }

    /** @param array<string,mixed> $data */
    public static function daerahEfektif(array $data): ?string
    {
        if (! array_key_exists('domisili_biaya', $data)) {
            return null;
        }

        return $data['domisili_biaya'] === 'dalam_tangerang_kota'
            ? 'Tangerang Kota'
            : trim((string) ($data['nama_daerah_luar'] ?? ''));
    }

    private SpmbService $spmbService;

    public function __construct(SpmbService $spmbService)
    {
        $this->spmbService = $spmbService;
    }

    /**
     * Simpan atau update formulir SPMB
     */
    public function simpan(Peserta $peserta, array $data): FormulirSpmb
    {
        if (($daerah = self::daerahEfektif($data)) !== null) {
            $data['daerah'] = $daerah;
        }

        $formulir = FormulirSpmb::where('peserta_id', $peserta->id)->first();
        $created = $formulir === null;
        $jenisKelaminSebelum = $formulir?->jenis_kelamin;

        if ($formulir) {
            $formulir->update($data);
        } else {
            $formulir = FormulirSpmb::create([
                'peserta_id' => $peserta->id,
                ...$data,
                'status_verifikasi' => 'draft',
            ]);
        }

        $formulir = $formulir->fresh();

        if ($created) {
            Event::dispatch(new ApplicantLifecycleChanged($peserta, 'biodata_completed'));
        }
        if (array_intersect(array_keys($data), ['nama_ayah', 'nama_ibu', 'telepon_ayah', 'telepon_ibu'])) {
            Event::dispatch(new ApplicantLifecycleChanged($peserta, 'parent_data_completed'));
        }
        if (array_intersect(array_keys($data), ['asal_sekolah', 'alamat_sekolah', 'nama_kontak_sekolah', 'telepon_kontak_sekolah'])) {
            Event::dispatch(new ApplicantLifecycleChanged($peserta, 'school_origin_completed'));
        }

        if (($data['jenis_kelamin'] ?? null) !== $jenisKelaminSebelum) {
            app(KuotaPendaftaranService::class)->rekalkulasiPeserta($peserta);
        }

        return $formulir;
    }

    /**
     * Submit formulir lengkap.
     *
     * Tahap 3 adalah formulir lengkap setelah pembayaran Tahap 2 terverifikasi.
     * Peserta yang sudah mengirim formulir dapat melanjutkan ke Tes Online
     * (Tahap 4). Pemeriksaan berkas tetap dapat dilakukan panitia pada tahap
     * wawancara tanpa menahan akses peserta pada tahap ini.
     */
    public function submit(Peserta $peserta): FormulirSpmb
    {
        $peserta->refresh();
        $formulir = $peserta->formulirSpmb;

        if (! $formulir) {
            throw new \Exception('Formulir belum diisi');
        }

        DB::transaction(function () use ($formulir, $peserta) {
            $formulir->update([
                'status_verifikasi' => 'terkirim',
                'catatan_verifikasi' => null,
                'diverifikasi_oleh' => null,
                'diverifikasi_pada' => now(),
            ]);
            $this->spmbService->selesaikanTahapan($peserta, 2);
            $peserta->tahapanSpmb?->refresh();
            if ($peserta->tahapanSpmb && $peserta->tahapanSpmb->tahap_saat_ini < 4) {
                $peserta->tahapanSpmb->tahap_saat_ini = 4;
                $peserta->tahapanSpmb->save();
            }
            Event::dispatch(new ApplicantLifecycleChanged($peserta, 'registration_completed'));
            Event::dispatch(new ApplicantLifecycleChanged($peserta, 'documents_submitted'));
        });

        return $formulir->fresh();
    }

    /**
     * Verifikasi formulir oleh admin
     * Tahap 2 = Isi Formulir
     */
    public function verifikasi(FormulirSpmb $formulir, Pengguna $admin): void
    {
        DB::transaction(function () use ($formulir, $admin) {
            $formulir->update([
                'status_verifikasi' => 'terverifikasi',
                'diverifikasi_oleh' => $admin->id,
                'diverifikasi_pada' => now(),
            ]);

            // Selesaikan tahap internal 2 (Isi Formulir), yang tampil sebagai Tahap 3.
            $this->spmbService->selesaikanTahapan($formulir->peserta, 2, $admin->id);
            $formulir->peserta->tahapanSpmb?->refresh();
            if ($formulir->peserta->tahapanSpmb && $formulir->peserta->tahapanSpmb->tahap_saat_ini < 4) {
                $formulir->peserta->tahapanSpmb->tahap_saat_ini = 4;
                $formulir->peserta->tahapanSpmb->save();
            }
            Event::dispatch(new ApplicantLifecycleChanged($formulir->peserta, 'verification_changed', ['status' => 'terverifikasi']));
        });
    }

    /**
     * Tolak formulir dengan catatan
     */
    public function tolak(FormulirSpmb $formulir, string $catatan, Pengguna $admin): void
    {
        $formulir->update([
            'status_verifikasi' => 'ditolak',
            'catatan_verifikasi' => $catatan,
            'diverifikasi_oleh' => $admin->id,
            'diverifikasi_pada' => now(),
        ]);
        Event::dispatch(new ApplicantLifecycleChanged($formulir->peserta, 'verification_changed', ['status' => 'ditolak']));
    }

    /**
     * Ambil formulir peserta
     */
    public function ambilFormulir(Peserta $peserta): ?FormulirSpmb
    {
        return $peserta->formulirSpmb;
    }

    /**
     * Cek apakah formulir sudah lengkap
     * Hanya cek field yang benar-benar wajib (minimal data)
     */
    public function cekKelengkapan(FormulirSpmb $formulir): array
    {
        $wajib = [
            'nama_lengkap' => 'Nama Lengkap',
            'tempat_lahir' => 'Kota Kelahiran',
            'tanggal_lahir' => 'Tanggal Lahir',
            'jenis_kelamin' => 'Jenis Kelamin',
            'asal_sekolah' => 'Asal Sekolah SMP',
            'nama_ayah' => 'Nama Ayah',
            'nama_ibu' => 'Nama Ibu',
        ];

        if ($formulir->peserta?->jenis_pendaftaran === Peserta::JENIS_PINDAHAN) {
            $wajib['nama_kontak_sekolah'] = 'Nama Operator/Bagian Kesiswaan Sekolah Asal';
            $wajib['telepon_kontak_sekolah'] = 'No. HP/WhatsApp Operator/Bagian Kesiswaan Sekolah Asal';
        }

        $kosong = [];
        foreach ($wajib as $field => $label) {
            if (empty($formulir->$field)) {
                $kosong[] = $label;
            }
        }

        return [
            'lengkap' => empty($kosong),
            'kosong' => $kosong,
        ];
    }

    /**
     * Validasi data formulir (untuk simpan draft - semua nullable)
     */
    public function validasi(array $data): array
    {
        return [
            // Data diri
            'nama_lengkap' => 'nullable|string|max:255',
            'tempat_lahir' => 'nullable|string|max:100',
            'provinsi_lahir' => 'nullable|string|max:100',
            'tanggal_lahir' => 'nullable|date|before:today',
            'jenis_kelamin' => 'nullable|in:L,P',
            'agama' => 'nullable|string|max:50',
            // Data fisik
            'tinggi_badan' => 'required|numeric|min:50|max:250',
            'berat_badan' => 'required|numeric|min:10|max:200',
            'lingkar_kepala' => 'required|numeric|min:30|max:80',
            'lingkar_dada' => 'required|numeric|min:30|max:200',
            'lingkar_pinggang' => 'required|numeric|min:30|max:200',
            'panjang_celana' => 'required|numeric|min:30|max:200',
            'ukuran_baju' => 'required|in:S,M,L,XL,XXL,XXXL',
            'ukuran_celana' => 'required|in:S,M,L,XL,XXL,XXXL',
            // Data tambahan
            'hobi' => 'nullable|string|max:255',
            'cita_cita' => 'nullable|string|max:255',
            'prestasi' => 'nullable|string|max:255',
            'jumlah_saudara' => 'nullable|integer|min:0|max:20',
            // Alamat
            'alamat_kelurahan' => 'nullable|string|max:100',
            'alamat_kecamatan' => 'nullable|string|max:100',
            'alamat_kota' => 'nullable|string|max:100',
            'alamat_provinsi' => 'nullable|string|max:100',
            'desa' => 'nullable|string|max:100',
            'daerah' => 'nullable|string|max:100',
            'kelompok' => 'nullable|string|max:100',
            'domisili_biaya' => 'required|in:dalam_tangerang_kota,luar_tangerang_kota',
            'nama_daerah_luar' => 'nullable|required_if:domisili_biaya,luar_tangerang_kota|string|max:100',
            // Kontak
            'telp_rumah' => 'nullable|string|max:20',
            'telepon' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:255',
            // Data orang tua
            'nama_ayah' => 'nullable|string|max:255',
            'pekerjaan_ayah' => 'nullable|string|max:100',
            'pendidikan_ayah' => 'nullable|string|max:50',
            'telepon_ayah' => 'nullable|string|max:20',
            'nama_ibu' => 'nullable|string|max:255',
            'pekerjaan_ibu' => 'nullable|string|max:100',
            'pendidikan_ibu' => 'nullable|string|max:50',
            'telepon_ibu' => 'nullable|string|max:20',
            // Data sekolah
            'asal_sekolah' => 'nullable|string|max:255',
            'alamat_sekolah' => 'nullable|string|max:255',
            'nama_kontak_sekolah' => 'nullable|string|max:255',
            'telepon_kontak_sekolah' => 'nullable|string|max:20',
            'nisn' => 'nullable|string|max:20',
            'tanggal_daftar' => 'nullable|date',
            // File dokumen
            'file_kk' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
            'file_akta' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
            'file_ijazah' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
            'file_bpjs' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
            'file_ktp_ibu' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
            'file_ktp_ayah' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
            // Berkas mutasi jalur pindahan (boleh menyusul)
            'file_mutasi_sekolah' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
            'file_mutasi_dapodik' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:2048',
            'foto' => 'nullable|file|mimes:jpg,jpeg,png|max:2048',
        ];
    }

    /**
     * Cek apakah formulir bisa diedit
     */
    public function bisaDiedit(FormulirSpmb $formulir): bool
    {
        return in_array($formulir->status_verifikasi, ['draft', 'ditolak']);
    }

    /**
     * Cek apakah formulir sudah disubmit
     */
    public function sudahDiSubmit(Peserta $peserta): bool
    {
        $formulir = $peserta->formulirSpmb;

        return $formulir && in_array($formulir->status_verifikasi, ['menunggu', 'terkirim', 'terverifikasi']);
    }
}

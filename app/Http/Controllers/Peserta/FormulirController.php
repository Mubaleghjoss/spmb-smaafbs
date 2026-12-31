<?php

namespace App\Http\Controllers\Peserta;

use App\Http\Controllers\Controller;
use App\Models\Peserta;
use App\Services\FormulirSpmbService;
use App\Services\KompresGambarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FormulirController extends Controller
{
    public function __construct(
        private FormulirSpmbService $formulirService,
        private KompresGambarService $kompresGambar,
    ) {}

    /**
     * Halaman isi formulir
     */
    public function isi(): View|RedirectResponse
    {
        $peserta = Peserta::find(session('peserta_id'));
        $formulir = $this->formulirService->ambilFormulir($peserta);

        // Cek apakah tahap 1 (Buat Akun) sudah selesai
        // Tahap 2 adalah Isi Formulir, jadi peserta bisa langsung isi setelah daftar
        if (! $peserta->tahapanSelesai(1)) {
            return redirect()->route('peserta.dashboard')
                ->with('error', 'Selesaikan pendaftaran akun terlebih dahulu');
        }

        if ($redirect = $this->redirectJikaBelumBayar($peserta)) {
            return $redirect;
        }

        // Jika sudah submit dan menunggu/terverifikasi, redirect ke review
        if ($formulir && in_array($formulir->status_verifikasi, ['menunggu', 'terverifikasi'])) {
            return redirect()->route('peserta.formulir.review');
        }

        return view('peserta.formulir.isi', compact('peserta', 'formulir'));
    }

    /**
     * Simpan formulir dan langsung submit untuk verifikasi
     */
    public function simpan(Request $request): RedirectResponse
    {
        $peserta = Peserta::find(session('peserta_id'));

        if ($redirect = $this->redirectJikaBelumBayar($peserta)) {
            return $redirect;
        }

        $aturan = $this->formulirService->validasi($request->all());
        if ($peserta->jenis_pendaftaran === Peserta::JENIS_PINDAHAN) {
            $aturan['nama_kontak_sekolah'] = 'required|string|max:255';
            $aturan['telepon_kontak_sekolah'] = 'required|string|max:20';
        }

        $validated = $request->validate($aturan, $this->pesanValidasi());

        foreach (['hobi', 'cita_cita'] as $field) {
            $validated[$field] = $this->normalisasiDaftarKoma($validated[$field] ?? null);
        }

        // Handle file uploads
        $fileFields = ['file_kk', 'file_akta', 'file_ijazah', 'file_bpjs', 'file_ktp_ibu', 'file_ktp_ayah', 'file_mutasi_sekolah', 'file_mutasi_dapodik', 'foto'];
        foreach ($fileFields as $field) {
            if ($request->hasFile($field)) {
                $validated[$field] = $this->kompresGambar->simpan($request->file($field), "formulir/{$peserta->id}");
            } else {
                unset($validated[$field]);
            }
        }

        // Simpan formulir
        $formulir = $this->formulirService->simpan($peserta, $validated);

        // Cek kelengkapan - hanya field yang benar-benar wajib
        $cek = $this->formulirService->cekKelengkapan($formulir);
        if (! $cek['lengkap']) {
            $fieldKosong = array_slice($cek['kosong'], 0, 5);
            $sisanya = count($cek['kosong']) - 5;
            $pesan = 'Data belum lengkap: '.implode(', ', $fieldKosong);
            if ($sisanya > 0) {
                $pesan .= " dan {$sisanya} field lainnya";
            }

            return redirect()->route('peserta.formulir.isi')
                ->with('error', $pesan);
        }

        // Formulir lengkap otomatis menyelesaikan Tahap 2 dan membuka Tahap 3.
        $this->formulirService->submit($peserta);

        return redirect()->route('peserta.pembayaran.formulir')
            ->with('success', 'Formulir lengkap berhasil dikirim. Lanjutkan Tahap 3: transfer dan upload bukti pembayaran formulir untuk mengamankan urutan kuota.');
    }

    /**
     * Submit formulir untuk verifikasi (legacy - redirect ke simpan)
     */
    public function submit(Request $request): RedirectResponse
    {
        return $this->simpan($request);
    }

    /**
     * Halaman review formulir
     */
    public function review(): View|RedirectResponse
    {
        $peserta = Peserta::with('tahapanSpmb')->find(session('peserta_id'));
        if ($redirect = $this->redirectJikaBelumBayar($peserta)) {
            return $redirect;
        }
        $formulir = $this->formulirService->ambilFormulir($peserta);

        if (! $formulir) {
            if (! $this->sudahLulusFinal($peserta)) {
                return redirect()->route('peserta.formulir.isi');
            }

            $formulir = \App\Models\FormulirSpmb::create([
                'peserta_id' => $peserta->id,
                'nama_lengkap' => $peserta->nama,
                'telepon' => $peserta->telepon,
                'email' => $peserta->email,
                'asal_sekolah' => $peserta->asal_sekolah,
                'status_verifikasi' => 'draft',
            ]);
        }

        // Ambil daftar kontak Tim SPMB dari pengaturan (bisa banyak nomor)
        $pengaturanService = app(\App\Services\PengaturanService::class);
        $kontakTimSpmb = $pengaturanService->ambilKontakTimSpmb();
        $whatsappSpmb = $pengaturanService->ambilSpmb()['whatsapp_spmb'] ?? '';

        return view('peserta.formulir.review', compact('peserta', 'formulir', 'whatsappSpmb', 'kontakTimSpmb'));
    }

    /**
     * Upload berkas tambahan (untuk melengkapi berkas yang belum ada)
     */
    public function uploadBerkas(Request $request): RedirectResponse
    {
        $peserta = Peserta::find(session('peserta_id'));
        if ($redirect = $this->redirectJikaBelumBayar($peserta)) {
            return $redirect;
        }
        $formulir = $this->formulirService->ambilFormulir($peserta);

        if (! $formulir) {
            return redirect()->route('peserta.formulir.isi')
                ->with('error', 'Formulir tidak ditemukan');
        }

        // Validasi field yang diizinkan
        $allowedFields = ['file_kk', 'file_akta', 'file_ijazah', 'file_bpjs', 'file_ktp_ibu', 'file_ktp_ayah', 'file_mutasi_sekolah', 'file_mutasi_dapodik'];
        $field = $request->input('field');

        if (! in_array($field, $allowedFields)) {
            return back()->with('error', 'Field tidak valid');
        }

        // Validasi file
        $request->validate([
            'berkas' => 'required|file|mimes:jpg,jpeg,png,pdf|max:2048',
        ], [
            'berkas.required' => 'File wajib dipilih',
            'berkas.mimes' => 'Format file harus JPG, JPEG, PNG, atau PDF',
            'berkas.max' => 'Ukuran file maksimal 2MB',
        ]);

        // Upload file (gambar dikompres otomatis; PDF disimpan apa adanya)
        $path = $this->kompresGambar->simpan($request->file('berkas'), "formulir/{$peserta->id}");

        // Update formulir
        $formulir->update([$field => $path]);

        $fieldLabels = [
            'file_kk' => 'Kartu Keluarga',
            'file_akta' => 'Akta Lahir',
            'file_ijazah' => 'Ijazah SMP',
            'file_bpjs' => 'Kartu BPJS',
            'file_ktp_ibu' => 'KTP Ibu',
            'file_ktp_ayah' => 'KTP Ayah',
            'file_mutasi_sekolah' => 'Surat Mutasi dari Sekolah',
            'file_mutasi_dapodik' => 'Surat Mutasi dari Dapodik',
        ];

        return redirect()->route('peserta.formulir.review')
            ->with('sukses', "Berkas {$fieldLabels[$field]} berhasil diunggah");
    }

    /**
     * Update semua data formulir dari halaman review.
     */
    public function updateDataFisik(Request $request): RedirectResponse
    {
        $peserta = Peserta::with('tahapanSpmb')->find(session('peserta_id'));
        if ($redirect = $this->redirectJikaBelumBayar($peserta)) {
            return $redirect;
        }
        $formulir = $this->formulirService->ambilFormulir($peserta);

        if (! $formulir) {
            if (! $this->sudahLulusFinal($peserta)) {
                return redirect()->route('peserta.formulir.isi')
                    ->with('error', 'Formulir tidak ditemukan');
            }

            $formulir = \App\Models\FormulirSpmb::create([
                'peserta_id' => $peserta->id,
                'status_verifikasi' => 'draft',
            ]);
        }

        $aturan = $this->formulirService->validasi($request->all());
        if ($peserta->jenis_pendaftaran === Peserta::JENIS_PINDAHAN) {
            $aturan['nama_kontak_sekolah'] = 'required|string|max:255';
            $aturan['telepon_kontak_sekolah'] = 'required|string|max:20';
        }

        $validated = $request->validate($aturan, $this->pesanValidasi());

        foreach (['hobi', 'cita_cita'] as $field) {
            $validated[$field] = $this->normalisasiDaftarKoma($validated[$field] ?? null);
        }

        foreach (['file_kk', 'file_akta', 'file_ijazah', 'file_bpjs', 'file_ktp_ibu', 'file_ktp_ayah', 'file_mutasi_sekolah', 'file_mutasi_dapodik', 'foto'] as $fileField) {
            unset($validated[$fileField]);
        }

        $this->formulirService->simpan($peserta, $validated);

        return redirect()->route('peserta.formulir.review')
            ->with('sukses', 'Data formulir berhasil diperbarui');
    }

    private function alurBayarDulu(Peserta $peserta): bool
    {
        $formulir = $this->formulirService->ambilFormulir($peserta);

        return filled($formulir?->kelompok)
            && filled($formulir?->desa)
            && in_array($formulir?->domisili_biaya, [
                \App\Models\FormulirSpmb::DOMISILI_DALAM_TANGERANG_KOTA,
                \App\Models\FormulirSpmb::DOMISILI_LUAR_TANGERANG_KOTA,
            ], true)
            && ($formulir?->domisili_biaya !== \App\Models\FormulirSpmb::DOMISILI_LUAR_TANGERANG_KOTA
                || filled($formulir?->nama_daerah_luar))
            && ! $peserta->tahapanSelesai(2);
    }

    private function redirectJikaBelumBayar(Peserta $peserta): ?RedirectResponse
    {
        if (! $this->alurBayarDulu($peserta)) {
            return null;
        }

        $pembayaran = app(\App\Services\PembayaranService::class)
            ->ambilPembayaranPeserta($peserta, 'formulir');

        if ($pembayaran?->status === 'terverifikasi') {
            return null;
        }

        return redirect()->route($pembayaran ? 'peserta.pembayaran.status-formulir' : 'peserta.pembayaran.formulir')
            ->with('error', $pembayaran
                ? 'Formulir lengkap terbuka setelah pembayaran formulir diverifikasi panitia.'
                : 'Silakan bayar formulir terlebih dahulu sebelum mengisi formulir lengkap.');
    }

    /**
     * Pesan validasi dalam bahasa Indonesia
     */
    private function pesanValidasi(): array
    {
        return [
            'nama_lengkap.required' => 'Nama lengkap wajib diisi',
            'tempat_lahir.required' => 'Kota kelahiran wajib diisi',
            'provinsi_lahir.required' => 'Provinsi kelahiran wajib diisi',
            'tanggal_lahir.required' => 'Tanggal lahir wajib diisi',
            'tanggal_lahir.before' => 'Tanggal lahir harus sebelum hari ini',
            'jenis_kelamin.required' => 'Jenis kelamin wajib dipilih',
            'jenis_kelamin.in' => 'Jenis kelamin tidak valid',
            'tinggi_badan.required' => 'Tinggi badan wajib diisi',
            'tinggi_badan.numeric' => 'Tinggi badan harus berupa angka',
            'berat_badan.required' => 'Berat badan wajib diisi',
            'berat_badan.numeric' => 'Berat badan harus berupa angka',
            'lingkar_kepala.required' => 'Lingkar kepala wajib diisi',
            'lingkar_kepala.numeric' => 'Lingkar kepala harus berupa angka',
            'hobi.required' => 'Hobi wajib diisi',
            'cita_cita.required' => 'Cita-cita wajib diisi',
            'jumlah_saudara.required' => 'Jumlah saudara wajib diisi',
            'alamat_kelurahan.required' => 'Kelurahan wajib diisi',
            'alamat_kecamatan.required' => 'Kecamatan wajib diisi',
            'alamat_kota.required' => 'Kota/Kabupaten wajib diisi',
            'alamat_provinsi.required' => 'Provinsi wajib diisi',
            'desa.required' => 'Desa wajib diisi',
            'daerah.required' => 'Daerah wajib diisi',
            'kelompok.required' => 'Kelompok wajib diisi',
            'telp_rumah.required' => 'Telepon rumah wajib diisi',
            'telepon.required' => 'No HP/WA siswa wajib diisi',
            'email.email' => 'Format email tidak valid',
            'nama_ayah.required' => 'Nama ayah wajib diisi',
            'pekerjaan_ayah.required' => 'Pekerjaan ayah wajib diisi',
            'telepon_ayah.required' => 'No HP/WA ayah wajib diisi',
            'nama_ibu.required' => 'Nama ibu wajib diisi',
            'pekerjaan_ibu.required' => 'Pekerjaan ibu wajib diisi',
            'telepon_ibu.required' => 'No HP/WA ibu wajib diisi',
            'asal_sekolah.required' => 'Asal sekolah wajib diisi',
            'nama_kontak_sekolah.required' => 'Nama operator atau bagian kesiswaan sekolah asal wajib diisi untuk jalur pindahan',
            'telepon_kontak_sekolah.required' => 'No. HP/WhatsApp operator atau bagian kesiswaan sekolah asal wajib diisi untuk jalur pindahan',
            'nisn.required' => 'NISN wajib diisi',
            'tanggal_daftar.required' => 'Tanggal daftar wajib diisi',
            'file_kk.mimes' => 'File KK harus berformat jpg, jpeg, png, atau pdf',
            'file_kk.max' => 'Ukuran file KK maksimal 2MB',
            'file_akta.mimes' => 'File Akta harus berformat jpg, jpeg, png, atau pdf',
            'file_akta.max' => 'Ukuran file Akta maksimal 2MB',
        ];
    }

    private function normalisasiDaftarKoma(?string $nilai): ?string
    {
        if ($nilai === null || trim($nilai) === '') {
            return null;
        }

        $items = preg_split('/[\r\n,]+/', $nilai) ?: [];
        $items = array_filter(array_map('trim', $items));

        return empty($items) ? null : implode(', ', array_values(array_unique($items)));
    }

    private function sudahLulusFinal(Peserta $peserta): bool
    {
        return ($peserta->tahapanSpmb?->status_kelulusan === 'lulus')
            && (bool) ($peserta->tahapanSpmb?->tahap_7_selesai ?? false);
    }
}

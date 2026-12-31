<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LogAktivitas;
use App\Models\Pembayaran;
use App\Models\FormulirSpmb;
use App\Models\Peserta;
use App\Models\SesiTes;
use App\Services\LogAktivitasService;
use App\Services\MonitoringUjianService;
use App\Services\VerifikasiSpmbService;
use App\Services\PembayaranService;
use App\Services\PesertaExportService;
use App\Enums\StatusPembayaran;
use App\Exceptions\DuplicatePembayaranException;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class VerifikasiSpmbController extends Controller
{
    public function __construct(
        private VerifikasiSpmbService $verifikasiService,
        private PembayaranService $pembayaranService
    ) {}


    /**
     * Perbarui status kuota peserta setelah kelayakannya berubah.
     * Dibungkus try/catch agar kegagalan hitung kuota tidak menggagalkan
     * aksi utama (verifikasi/penolakan tetap tersimpan).
     */
    private function rekalkulasiKuota(?Peserta $peserta): void
    {
        if (! $peserta) {
            return;
        }

        try {
            app(\App\Services\KuotaPendaftaranService::class)->rekalkulasiPeserta($peserta);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning(
                'Gagal rekalkulasi kuota: ' . $e->getMessage(),
                ['peserta_id' => $peserta->id]
            );
        }
    }

    /**
     * Catat aktivitas yang mengubah data (pintasan internal).
     *
     * @param  array<string, mixed>  $data
     */
    private function catatLog(
        string $aksi,
        string $kategori,
        string $keterangan,
        ?\Illuminate\Database\Eloquent\Model $subjek = null,
        array $data = [],
        ?int $tahunAjaranId = null,
    ): void {
        app(LogAktivitasService::class)->catat(
            $aksi, $kategori, $keterangan, $subjek, $data, $tahunAjaranId
        );
    }

    /**
     * Dashboard verifikasi
     */
    public function index(Request $request): View
    {
        $statistik = $this->verifikasiService->ambilStatistik();

        // Ambil daftar peserta dengan filter
        $filter = $request->only(['tahap', 'status', 'cari', 'antrean']);
        // Default halaman menampilkan peserta sesuai filter tahap yang dipilih.
        // Mode antrean verifikasi tetap tersedia secara eksplisit melalui antrean=1.
        $filter['antrean'] = $request->boolean('antrean', false);
        if ($filter['antrean']) {
            $peserta = $this->verifikasiService
                ->ambilDaftarAntreanMenunggu($this->perPage(request(), 15), $filter['cari'] ?? null)
                ->withQueryString();
        } else {
            $peserta = Peserta::with(['tahapanSpmb', 'formulirSpmb', 'pembayaran', 'sesiTes.tes', 'wawancara', 'tahunAjaran', 'gelombangPendaftaran'])
                ->when(!empty($filter['tahap']), function ($q) use ($filter) {
                    $q->whereHas('tahapanSpmb', fn($t) => $t->where('tahap_saat_ini', $filter['tahap']));
                })
                ->when(!empty($filter['cari']), function ($q) use ($filter) {
                    $q->where(function ($query) use ($filter) {
                        $query->where('nama', 'like', "%{$filter['cari']}%")
                              ->orWhere('nomor_pendaftaran', 'like', "%{$filter['cari']}%");
                    });
                })
                ->latest()
                ->paginate($this->perPage(request(), 15))
                ->withQueryString();
        }

        if ($filter['antrean']) {
            $peserta->getCollection()->load(['tahunAjaran', 'gelombangPendaftaran']);
        }

        return view('admin.verifikasi.index', compact('statistik', 'peserta', 'filter'));
    }

    public function grupWa(Request $request): View
    {
        $filter = $request->only(['status', 'cari']);
        $status = $filter['status'] ?? 'semua';
        $allowedStatuses = ['semua', 'belum', 'sudah', 'dikecualikan'];
        if (! in_array($status, $allowedStatuses, true)) {
            $status = 'semua';
        }

        $peserta = Peserta::with(['tahapanSpmb.grupWaPenanda', 'formulirSpmb'])
            ->whereHas('tahapanSpmb', function ($query) use ($status, $filter): void {
                $query->where('tahap_saat_ini', '>=', 4)
                    ->when($status !== 'semua', fn ($q) => $q->where('grup_wa_status', $status));
            })
            ->when(! empty($filter['cari']), function ($query) use ($filter): void {
                $query->where(function ($q) use ($filter): void {
                    $q->where('nama', 'like', "%{$filter['cari']}%")
                        ->orWhere('nomor_pendaftaran', 'like', "%{$filter['cari']}%");
                });
            })
            ->latest()
            ->paginate($this->perPage($request, 15))
            ->withQueryString();

        $filter['status'] = $status;

        return view('admin.verifikasi.grup-wa', compact('peserta', 'filter'));
    }

    public function tandaiGrupWa(Request $request, Peserta $peserta): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:belum,sudah,dikecualikan'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ]);

        $tahapan = $peserta->tahapanSpmb;
        abort_unless($tahapan && $tahapan->tahap_saat_ini >= 4, 404, 'Peserta belum masuk Tahap 4 atau lebih.');

        $ditandaiSudah = $data['status'] === 'sudah';
        $tahapan->forceFill([
            'grup_wa_status' => $data['status'],
            'grup_wa_ditandai_pada' => now(),
            'grup_wa_ditandai_oleh' => auth('pengguna')->id(),
            'grup_wa_catatan' => $data['catatan'] ?? null,
        ])->save();

        $this->catatLog(
            'grup_wa.tandai_peserta',
            LogAktivitas::KAT_PENGATURAN,
            "Menandai status grup WhatsApp {$peserta->nama}: {$data['status']}",
            $peserta,
            ['status' => $data['status'], 'catatan' => $data['catatan'] ?? null],
            $peserta->tahun_ajaran_id,
        );

        return redirect()->route('admin.verifikasi.grup-wa', $request->only(['status', 'cari', 'page']))
            ->with('success', $ditandaiSudah
                ? "{$peserta->nama} ditandai sudah masuk grup WhatsApp."
                : "Status grup WhatsApp {$peserta->nama} diperbarui.");
    }

    public function bulkTandaiGrupWa(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:belum,sudah,dikecualikan'],
            'peserta_ids' => ['required', 'array', 'min:1'],
            'peserta_ids.*' => ['integer', 'distinct', 'exists:peserta,id'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ]);

        $pesertaTerpilih = Peserta::with('tahapanSpmb')
            ->whereIn('id', $data['peserta_ids'])
            ->whereHas('tahapanSpmb', fn ($query) => $query->where('tahap_saat_ini', '>=', 4))
            ->get();

        abort_if($pesertaTerpilih->isEmpty(), 422, 'Tidak ada peserta Tahap 4 ke atas yang valid untuk diproses.');

        DB::transaction(function () use ($data, $pesertaTerpilih): void {
            foreach ($pesertaTerpilih as $peserta) {
                $peserta->tahapanSpmb->forceFill([
                    'grup_wa_status' => $data['status'],
                    'grup_wa_ditandai_pada' => now(),
                    'grup_wa_ditandai_oleh' => auth('pengguna')->id(),
                    'grup_wa_catatan' => $data['catatan'] ?? null,
                ])->save();

                $this->catatLog(
                    'grup_wa.bulk_tandai_peserta',
                    LogAktivitas::KAT_PENGATURAN,
                    "Bulk menandai status grup WhatsApp {$peserta->nama}: {$data['status']}",
                    $peserta,
                    ['status' => $data['status'], 'catatan' => $data['catatan'] ?? null],
                    $peserta->tahun_ajaran_id,
                );
            }
        });

        return redirect()->route('admin.verifikasi.grup-wa', $request->only(['status', 'cari', 'page']))
            ->with('success', $pesertaTerpilih->count().' peserta berhasil diperbarui ke status '.str_replace('_', ' ', $data['status']).'.');
    }

/**
     * Menampilkan yang dikerjakan peserta, yang diverifikasi admin,
     * jumlah antrean, dan pintasan ke halaman verifikasi + pengaturan tiap tahap.
     */
    public function alurTahap(): View
    {
        $statistik = $this->verifikasiService->ambilStatistik();

        // Jumlah wawancara menunggu (tahap 5): sudah lolos tes, belum lolos wawancara
        $wawancaraMenunggu = \App\Models\Peserta::whereHas('tahapanSpmb', function ($q) {
            $q->where('tahap_4_selesai', true)
                ->where('tahap_5_selesai', false);
        })->whereHas('wawancara', function ($q) {
            $q->lengkapUntukReview()
                ->whereNotNull('diisi_peserta_pada')
                ->where('hasil_wawancara', 'menunggu');
        })->count();

        // Kelulusan menunggu keputusan (tahap 7): di tahap 7 tapi status masih menunggu
        $kelulusanMenunggu = \App\Models\Peserta::whereHas('tahapanSpmb', function ($q) {
            $q->where('tahap_saat_ini', 7)
              ->where(function ($s) {
                  $s->whereNull('status_kelulusan')->orWhere('status_kelulusan', 'menunggu');
              });
        })->count();

        return view('admin.verifikasi.alur-tahap', compact('statistik', 'wawancaraMenunggu', 'kelulusanMenunggu'));
    }

    /**
     * Daftar peserta untuk verifikasi
     */
    public function daftarPeserta(Request $request): View
    {
        $filter = $request->only(['tahap', 'status', 'cari']);
        $peserta = $this->verifikasiService->ambilDaftarVerifikasi($filter, $this->perPage($request, 15));
        return view('admin.verifikasi.daftar-peserta', compact('peserta', 'filter'));
    }

    /**
     * Daftar pembayaran formulir menunggu verifikasi
     */
    public function pembayaranFormulir(Request $request): View
    {
        $pembayaran = $this->verifikasiService->ambilPembayaranMenunggu('formulir', $this->perPage($request, 15));

        // Ambil peserta yang belum upload bukti pembayaran formulir (tahap 3)
        $pesertaBelumUpload = Peserta::with('tahapanSpmb')
            ->whereHas('tahapanSpmb', fn($q) => $q->where('tahap_saat_ini', 3))
            ->whereDoesntHave('pembayaran', fn($q) => $q->where('jenis', 'formulir'))
            ->get();

        return view('admin.verifikasi.pembayaran-formulir', compact('pembayaran', 'pesertaBelumUpload'));
    }

    /**
     * Upload bukti pembayaran formulir oleh admin (bantuan Tim SPMB)
     */
    public function uploadBuktiFormulir(Request $request, Peserta $peserta): RedirectResponse
    {
        $request->validate([
            'bukti' => 'required|image|mimes:jpeg,png,jpg|max:2048',
        ], [
            'bukti.required' => 'Bukti pembayaran wajib diupload',
            'bukti.image'    => 'File harus berupa gambar',
            'bukti.mimes'    => 'Format file harus jpeg, png, atau jpg',
            'bukti.max'      => 'Ukuran file maksimal 2MB',
        ]);

        return $this->uploadBuktiBantuan($request, $peserta, [
            'jenis'            => 'formulir',
            'storage_folder'   => 'pembayaran/formulir',
            'redirect_route'   => 'admin.verifikasi.pembayaran-formulir',
            'pesan_sukses'     => "Bukti pembayaran untuk {$peserta->nama} berhasil diupload dan masuk daftar menunggu verifikasi.",
        ]);
    }

    /**
     * Detail pembayaran formulir
     */
    public function detailPembayaranFormulir(Pembayaran $pembayaran): View
    {
        $pembayaran->load('peserta');
        return view('admin.verifikasi.detail-pembayaran', compact('pembayaran'));
    }

    /**
     * Verifikasi pembayaran formulir
     */
    public function verifikasiPembayaranFormulir(Pembayaran $pembayaran): RedirectResponse
    {
        // Generate nomor kwitansi
        $kwitansiService = app(\App\Services\KwitansiService::class);
        $nomorKwitansi = $kwitansiService->generateNomorKwitansi();
        $pembayaran->update(['nomor_kwitansi' => $nomorKwitansi]);

        $this->verifikasiService->verifikasiPembayaranFormulir($pembayaran, auth('pengguna')->user());

        $this->catatLog(
            'pembayaran.verifikasi_formulir',
            LogAktivitas::KAT_PEMBAYARAN,
            "Memverifikasi pembayaran formulir {$pembayaran->peserta?->nama} (kwitansi {$nomorKwitansi})",
            $pembayaran->peserta,
            ['pembayaran_id' => $pembayaran->id, 'jenis' => 'formulir', 'nomor_kwitansi' => $nomorKwitansi],
            $pembayaran->peserta?->tahun_ajaran_id,
        );

        $this->rekalkulasiKuota($pembayaran->peserta);

        return redirect()->route('admin.verifikasi.pembayaran-formulir')
            ->with('success', "Pembayaran berhasil diverifikasi. No. Kwitansi: {$nomorKwitansi}");
    }

    /**
     * Tolak pembayaran formulir
     */
    public function tolakPembayaranFormulir(Request $request, Pembayaran $pembayaran): RedirectResponse
    {
        $request->validate(['alasan' => 'required|string|max:500']);
        $this->verifikasiService->tolakPembayaranFormulir($pembayaran, $request->alasan, auth('pengguna')->user());

        $this->catatLog(
            'pembayaran.tolak_formulir',
            LogAktivitas::KAT_PEMBAYARAN,
            "Menolak pembayaran formulir {$pembayaran->peserta?->nama}",
            $pembayaran->peserta,
            ['pembayaran_id' => $pembayaran->id, 'jenis' => 'formulir', 'alasan' => $request->alasan],
            $pembayaran->peserta?->tahun_ajaran_id,
        );

        $this->rekalkulasiKuota($pembayaran->peserta);

        return redirect()->route('admin.verifikasi.pembayaran-formulir')
            ->with('success', 'Pembayaran ditolak');
    }

    /**
     * Cetak kwitansi pembayaran
     */
    public function cetakKwitansi(Pembayaran $pembayaran): View
    {
        // Hanya bisa cetak jika sudah terverifikasi
        if ($pembayaran->status !== 'terverifikasi') {
            abort(404, 'Kwitansi tidak tersedia');
        }

        $kwitansiService = app(\App\Services\KwitansiService::class);
        $kwitansi = $kwitansiService->ambilKwitansi($pembayaran);

        return view('admin.verifikasi.cetak-kwitansi', compact('kwitansi', 'pembayaran'));
    }

    /**
     * Daftar formulir menunggu verifikasi
     */
    public function formulir(Request $request): View
    {
        $filter = $request->input('filter', 'menunggu');

        if ($filter === 'semua') {
            $formulir = FormulirSpmb::with('peserta')
                ->whereIn('status_verifikasi', ['menunggu', 'terverifikasi', 'ditolak'])
                ->latest()
                ->paginate($this->perPage(request(), 15));
        } elseif ($filter === 'belum_lengkap') {
            $formulir = FormulirSpmb::with('peserta')
                ->where(function($q) {
                    $q->whereNull('file_kk')
                      ->orWhereNull('file_akta')
                      ->orWhereNull('file_ijazah')
                      ->orWhereNull('file_bpjs')
                      ->orWhereNull('file_ktp_ibu')
                      ->orWhereNull('file_ktp_ayah');
                })
                ->latest()
                ->paginate($this->perPage(request(), 15));
        } else {
            $formulir = $this->verifikasiService->ambilFormulirMenunggu($this->perPage($request, 15));
        }

        // Statistik — WAJIB lewat whereHas('peserta') agar ikut ter-scope
        // periode aktif DAN jalur pendaftaran aktif (PeriodeScope + JalurScope).
        $statistik = [
            'total' => FormulirSpmb::whereIn('status_verifikasi', ['menunggu', 'terverifikasi', 'ditolak'])->whereHas('peserta')->count(),
            'menunggu' => FormulirSpmb::where('status_verifikasi', 'menunggu')->whereHas('peserta')->count(),
            'terverifikasi' => FormulirSpmb::where('status_verifikasi', 'terverifikasi')->whereHas('peserta')->count(),
            'ditolak' => FormulirSpmb::where('status_verifikasi', 'ditolak')->whereHas('peserta')->count(),
            'belum_lengkap' => FormulirSpmb::whereHas('peserta')->where(function($q) {
                $q->whereNull('file_kk')
                  ->orWhereNull('file_akta')
                  ->orWhereNull('file_ijazah')
                  ->orWhereNull('file_bpjs')
                  ->orWhereNull('file_ktp_ibu')
                  ->orWhereNull('file_ktp_ayah');
            })->count(),
        ];

        return view('admin.verifikasi.formulir', compact('formulir', 'filter', 'statistik'));
    }

    /**
     * Export data formulir ke Excel/CSV
     */
    public function eksporFormulir(Request $request)
    {
        $formulir = FormulirSpmb::with('peserta')
            ->whereIn('status_verifikasi', ['menunggu', 'terverifikasi', 'ditolak'])
            ->get();

        $filename = 'data-formulir-spmb-' . date('Y-m-d-His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $columns = [
            'No', 'No Pendaftaran', 'Nama Lengkap', 'Tempat Lahir', 'Tanggal Lahir',
            'Jenis Kelamin', 'Asal Sekolah', 'NISN', 'Nama Ayah', 'Nama Ibu',
            'Pekerjaan Ayah', 'Pekerjaan Ibu', 'Alamat Kelurahan', 'Alamat Kecamatan',
            'Alamat Kota', 'Alamat Provinsi', 'Telepon Siswa', 'Telepon Ayah', 'Telepon Ibu',
            'Status Verifikasi', 'File KK', 'File Akta', 'File Ijazah', 'File BPJS',
            'File KTP Ibu', 'File KTP Ayah'
        ];

        $callback = function() use ($formulir, $columns) {
            $file = fopen('php://output', 'w');
            // BOM for UTF-8
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($file, $columns, ';');

            $no = 1;
            foreach ($formulir as $f) {
                fputcsv($file, [
                    $no++,
                    $f->peserta->nomor_pendaftaran ?? '-',
                    $f->nama_lengkap ?? '-',
                    $f->tempat_lahir ?? '-',
                    $f->tanggal_lahir?->format('d/m/Y') ?? '-',
                    $f->jenis_kelamin === 'L' ? 'Laki-laki' : ($f->jenis_kelamin === 'P' ? 'Perempuan' : '-'),
                    $f->asal_sekolah ?? '-',
                    $f->nisn ?? '-',
                    $f->nama_ayah ?? '-',
                    $f->nama_ibu ?? '-',
                    $f->pekerjaan_ayah ?? '-',
                    $f->pekerjaan_ibu ?? '-',
                    $f->alamat_kelurahan ?? '-',
                    $f->alamat_kecamatan ?? '-',
                    $f->alamat_kota ?? '-',
                    $f->alamat_provinsi ?? '-',
                    $f->telepon ?? '-',
                    $f->telepon_ayah ?? '-',
                    $f->telepon_ibu ?? '-',
                    ucfirst($f->status_verifikasi),
                    $f->file_kk ? 'Sudah Upload' : 'Belum Upload',
                    $f->file_akta ? 'Sudah Upload' : 'Belum Upload',
                    $f->file_ijazah ? 'Sudah Upload' : 'Belum Upload',
                    $f->file_bpjs ? 'Sudah Upload' : 'Belum Upload',
                    $f->file_ktp_ibu ? 'Sudah Upload' : 'Belum Upload',
                    $f->file_ktp_ayah ? 'Sudah Upload' : 'Belum Upload',
                ], ';');
            }
            fclose($file);
        };

        return Response::stream($callback, 200, $headers);
    }

    /**
     * Detail formulir
     */
    public function detailFormulir(FormulirSpmb $formulir): View
    {
        $formulir->load('peserta');
        return view('admin.verifikasi.detail-formulir', compact('formulir'));
    }

    /**
     * Verifikasi formulir
     */
    public function verifikasiFormulir(FormulirSpmb $formulir): RedirectResponse
    {
        $this->verifikasiService->verifikasiFormulir($formulir, auth('pengguna')->user());

        $this->rekalkulasiKuota($formulir->peserta);

        $this->catatLog(
            'formulir.verifikasi',
            LogAktivitas::KAT_FORMULIR,
            'Menyetujui formulir biodata ' . ($formulir->peserta?->nama ?? $formulir->nama_lengkap),
            $formulir->peserta ?? $formulir,
            tahunAjaranId: $formulir->peserta?->tahun_ajaran_id,
        );

        return redirect()->route('admin.verifikasi.formulir')
            ->with('success', 'Formulir berhasil diverifikasi');
    }

    /**
     * Tolak formulir
     */
    public function tolakFormulir(Request $request, FormulirSpmb $formulir): RedirectResponse
    {
        $request->validate(['alasan' => 'required|string|max:500']);
        $this->verifikasiService->tolakFormulir($formulir, $request->alasan, auth('pengguna')->user());

        $this->rekalkulasiKuota($formulir->peserta);

        $this->catatLog(
            'formulir.tolak',
            LogAktivitas::KAT_FORMULIR,
            'Menolak formulir biodata ' . ($formulir->peserta?->nama ?? $formulir->nama_lengkap),
            $formulir->peserta ?? $formulir,
            ['alasan' => $request->alasan],
            $formulir->peserta?->tahun_ajaran_id,
        );

        return redirect()->route('admin.verifikasi.formulir')
            ->with('success', 'Formulir ditolak');
    }

    /**
     * Daftar pelunasan menunggu verifikasi
     */
    public function pelunasan(Request $request): View
    {
        $pembayaran = $this->verifikasiService->ambilPembayaranMenunggu('pertama', $this->perPage($request, 15));

        // Ambil peserta yang belum upload bukti pelunasan (tahap 6)
        $pesertaBelumUpload = Peserta::with('tahapanSpmb')
            ->whereHas('tahapanSpmb', fn($q) => $q->where('tahap_saat_ini', 6))
            ->whereDoesntHave('pembayaran', fn($q) => $q->where('jenis', 'pertama'))
            ->get();

        return view('admin.verifikasi.pelunasan', compact('pembayaran', 'pesertaBelumUpload'));
    }

    /**
     * Upload bukti pelunasan oleh admin (bantuan Tim SPMB)
     */
    public function uploadBuktiPelunasan(Request $request, Peserta $peserta): RedirectResponse
    {
        $request->validate([
            'bukti'   => 'required|image|mimes:jpeg,png,jpg|max:2048',
            'nominal' => 'required|numeric|min:1',
        ], [
            'bukti.required'   => 'Bukti pembayaran wajib diupload',
            'bukti.image'      => 'File harus berupa gambar',
            'bukti.mimes'      => 'Format file harus jpeg, png, atau jpg',
            'bukti.max'        => 'Ukuran file maksimal 2MB',
            'nominal.required' => 'Nominal pembayaran wajib diisi',
            'nominal.numeric'  => 'Nominal harus berupa angka',
        ]);

        return $this->uploadBuktiBantuan($request, $peserta, [
            'jenis'          => 'pertama',
            'storage_folder' => 'pembayaran/pertama',
            'redirect_route' => 'admin.verifikasi.pelunasan',
            'pesan_sukses'   => "Bukti pembayaran tahap pertama untuk {$peserta->nama} berhasil diupload dan masuk daftar menunggu verifikasi.",
            'nominal'        => $request->nominal,
        ]);
    }

    /**
     * Helper untuk upload bukti pembayaran oleh Tim SPMB.
     * Digunakan oleh uploadBuktiFormulir dan uploadBuktiPelunasan.
     *
     * Upload bantuan harus tetap mengikuti pemeriksaan dua langkah: simpan sebagai
     * menunggu, kemudian admin lain/aksi verifikasi yang secara eksplisit menerima.
     * @param array{jenis: string, storage_folder: string, redirect_route: string, pesan_sukses: string, nominal?: numeric} $config
     */
    private function uploadBuktiBantuan(Request $request, Peserta $peserta, array $config): RedirectResponse
    {
        try {
            $this->pembayaranService->uploadBukti(
                $peserta,
                $config['jenis'],
                $request->file('bukti'),
                $config['nominal'] ?? null,
            );
        } catch (DuplicatePembayaranException $e) {
            return redirect()->route($config['redirect_route'])->with('error', $e->getMessage());
        }

        return redirect()->route($config['redirect_route'])->with('success', $config['pesan_sukses']);
    }

    /**
     * Detail pelunasan
     */
    public function detailPelunasan(Pembayaran $pembayaran): View
    {
        $pembayaran->load('peserta');
        return view('admin.verifikasi.detail-pelunasan', compact('pembayaran'));
    }

    /**
     * Verifikasi pelunasan
     */
    public function verifikasiPelunasan(Pembayaran $pembayaran): RedirectResponse
    {
        $this->verifikasiService->verifikasiPelunasan($pembayaran, auth('pengguna')->user());

        $this->catatLog(
            'pembayaran.verifikasi_pertama',
            LogAktivitas::KAT_PEMBAYARAN,
            "Memverifikasi pembayaran tahap pertama {$pembayaran->peserta?->nama}",
            $pembayaran->peserta,
            ['pembayaran_id' => $pembayaran->id, 'jenis' => 'pertama'],
            $pembayaran->peserta?->tahun_ajaran_id,
        );

        return redirect()->route('admin.verifikasi.pelunasan')
            ->with('success', 'Pembayaran tahap pertama berhasil diverifikasi.');
    }

    /**
     * Tolak pelunasan
     */
    public function tolakPelunasan(Request $request, Pembayaran $pembayaran): RedirectResponse
    {
        $request->validate(['alasan' => 'required|string|max:500']);
        $this->verifikasiService->tolakPelunasan($pembayaran, $request->alasan, auth('pengguna')->user());

        $this->catatLog(
            'pembayaran.tolak_pertama',
            LogAktivitas::KAT_PEMBAYARAN,
            "Menolak pembayaran tahap pertama {$pembayaran->peserta?->nama}",
            $pembayaran->peserta,
            ['pembayaran_id' => $pembayaran->id, 'jenis' => 'pertama', 'alasan' => $request->alasan],
            $pembayaran->peserta?->tahun_ajaran_id,
        );

        return redirect()->route('admin.verifikasi.pelunasan')
            ->with('success', 'Pelunasan ditolak');
    }

    /**
     * Daftar hasil tes yang perlu verifikasi (peserta tidak lulus)
     */
    public function hasilTes(): View
    {
        $jumlahLulusOtomatis = $this->prosesSesiTesLulusOtomatis();

        $sesiMenunggu = SesiTes::with(['peserta', 'tes'])
            ->where('status', 'selesai')
            ->where(function ($q) {
                $q->where('status_verifikasi_tes', 'menunggu')
                  ->orWhereNull('status_verifikasi_tes');
            })
            ->where(function ($q) {
                $q->whereNull('permohonan_ulang_status')
                  ->orWhere('permohonan_ulang_status', '!=', SesiTes::PERMOHONAN_ULANG_PENDING);
            })
            ->whereHas('peserta')
            ->whereHas('tes', function ($q) {
                $q->whereColumn('sesi_tes.nilai', '<', 'tes.nilai_lulus');
            })
            ->latest()
            ->paginate($this->perPage(request(), 15));

        $permohonanTimeout = SesiTes::with(['peserta', 'tes'])
            ->where('status', 'timeout')
            ->where('permohonan_ulang_status', SesiTes::PERMOHONAN_ULANG_PENDING)
            ->whereHas('peserta')
            ->whereHas('tes')
            ->latest('permohonan_ulang_pada')
            ->paginate($this->perPage(request(), 10), ['*'], 'permohonan_page');

        return view('admin.verifikasi.hasil-tes', compact('sesiMenunggu', 'jumlahLulusOtomatis', 'permohonanTimeout'));
    }

    /**
     * Loloskan peserta yang tidak lulus tes
     * Peserta harus menyelesaikan semua tes sebelum lanjut ke tahap berikutnya
     */
    public function loloskanHasilTes(Request $request, \App\Models\SesiTes $sesi): RedirectResponse
    {
        $request->validate([
            'catatan' => 'required|string|max:500',
        ]);

        $admin = auth('pengguna')->user();
        $sesi->loadMissing(['peserta', 'tes']);

        if (!$sesi->peserta || !$sesi->tes) {
            return redirect()->route('admin.verifikasi.hasil-tes')
                ->with('error', 'Data sesi tes tidak lengkap atau peserta sudah tidak ditemukan.');
        }

        $sesi->update([
            'status_verifikasi_tes' => 'diloloskan',
            'catatan_verifikasi' => $request->catatan,
            'diverifikasi_oleh' => $admin->id,
            'diverifikasi_pada' => now(),
        ]);

        $pesan = "Tes '{$sesi->tes->nama}' untuk {$sesi->peserta->nama} berhasil diloloskan.";

        if ($this->cekDanSelesaikanTahapTes($sesi->peserta, $admin)) {
            $pesan .= " Semua tes selesai, peserta lanjut ke tahap berikutnya.";
        } else {
            $pesan .= " Peserta masih perlu menyelesaikan tes lainnya.";
        }

        return redirect()->route('admin.verifikasi.hasil-tes')
            ->with('success', $pesan);
    }

    /**
     * Tolak peserta yang tidak lulus tes - peserta bisa mengulang tes
     */
    public function tolakHasilTes(Request $request, \App\Models\SesiTes $sesi): RedirectResponse
    {
        $request->validate(['alasan' => 'required|string|max:500']);

        $admin = auth('pengguna')->user();
        $pesertaNama = $sesi->peserta->nama;
        $tesNama = $sesi->tes->nama;

        // Hapus sesi tes sehingga peserta bisa mengulang
        $sesi->jawabanPeserta()->delete();
        $sesi->delete();

        return redirect()->route('admin.verifikasi.hasil-tes')
            ->with('success', "Sesi tes '{$tesNama}' untuk {$pesertaNama} dihapus. Peserta dapat mengulang tes.");
    }

    public function setujuiPerpanjanganTimeout(Request $request, SesiTes $sesi): RedirectResponse
    {
        $maxMenit = max((int) ($sesi->tes?->durasi_menit ?? 60), 1);

        $request->validate([
            'menit' => "required|integer|min:1|max:{$maxMenit}",
            'catatan' => 'nullable|string|max:500',
        ]);

        // Sesi yang waktunya habis boleh ditambah waktu oleh admin, baik peserta
        // sudah mengajukan permohonan maupun belum (inisiatif admin).
        if ($sesi->status !== 'timeout') {
            return $this->kembaliVerifikasi($request, 'error', 'Hanya sesi yang waktunya habis yang bisa ditambah waktu di sini.');
        }

        try {
            app(MonitoringUjianService::class)->setujuiPerpanjanganTimeout(
                $sesi,
                (int) $request->menit,
                auth('pengguna')->id(),
                $request->catatan
            );

            $this->catatLog(
                'ujian.tambah_waktu',
                LogAktivitas::KAT_UJIAN,
                "Menambah waktu {$request->menit} menit pada tes '{$sesi->tes?->nama}' untuk {$sesi->peserta?->nama}",
                $sesi->peserta,
                [
                    'sesi_id' => $sesi->id,
                    'tes' => $sesi->tes?->nama,
                    'menit' => (int) $request->menit,
                    'catatan' => $request->catatan,
                ],
                $sesi->peserta?->tahun_ajaran_id,
            );

            return $this->kembaliVerifikasi($request, 'success', "Perpanjangan {$request->menit} menit untuk {$sesi->peserta?->nama} disetujui. Peserta bisa melanjutkan tes.");
        } catch (\Exception $e) {
            return $this->kembaliVerifikasi($request, 'error', $e->getMessage());
        }
    }

    public function setujuiUlangTimeout(Request $request, SesiTes $sesi): RedirectResponse
    {
        $request->validate([
            'catatan' => 'nullable|string|max:500',
        ]);

        if ($sesi->status !== 'timeout') {
            return $this->kembaliVerifikasi($request, 'error', 'Hanya sesi yang waktunya habis yang bisa diulang dari awal di sini.');
        }

        try {
            app(MonitoringUjianService::class)->setujuiUlangDariAwalTimeout(
                $sesi,
                auth('pengguna')->id(),
                $request->catatan
            );

            $this->catatLog(
                'ujian.ulang_dari_awal',
                LogAktivitas::KAT_UJIAN,
                "Menyetujui pengulangan tes '{$sesi->tes?->nama}' dari awal untuk {$sesi->peserta?->nama}",
                $sesi->peserta,
                ['sesi_id' => $sesi->id, 'tes' => $sesi->tes?->nama, 'catatan' => $request->catatan],
                $sesi->peserta?->tahun_ajaran_id,
            );

            return $this->kembaliVerifikasi($request, 'success', "Permohonan ulang dari 0 untuk {$sesi->peserta?->nama} disetujui.");
        } catch (\Exception $e) {
            return $this->kembaliVerifikasi($request, 'error', $e->getMessage());
        }
    }

    public function tolakPermohonanTimeout(Request $request, SesiTes $sesi): RedirectResponse
    {
        $request->validate([
            'catatan' => 'nullable|string|max:500',
        ]);

        try {
            app(MonitoringUjianService::class)->tolakPermohonanTimeout(
                $sesi,
                auth('pengguna')->id(),
                $request->catatan ?: 'Ditolak oleh admin'
            );

            $this->catatLog(
                'ujian.tolak_permohonan',
                LogAktivitas::KAT_UJIAN,
                "Menolak permohonan tes '{$sesi->tes?->nama}' dari {$sesi->peserta?->nama}",
                $sesi->peserta,
                ['sesi_id' => $sesi->id, 'tes' => $sesi->tes?->nama, 'catatan' => $request->catatan],
                $sesi->peserta?->tahun_ajaran_id,
            );

            return $this->kembaliVerifikasi($request, 'success', "Permohonan {$sesi->peserta?->nama} ditolak.");
        } catch (\Exception $e) {
            return $this->kembaliVerifikasi($request, 'error', $e->getMessage());
        }
    }

    /**
     * Kembali ke halaman asal aksi: monitoring ujian (jika dipicu dari sana)
     * atau halaman verifikasi hasil tes.
     */
    private function kembaliVerifikasi(Request $request, string $tipe, string $pesan): RedirectResponse
    {
        if ($request->filled('kembali_ke')) {
            return redirect()->to($request->kembali_ke)->with($tipe, $pesan);
        }

        return redirect()->route('admin.verifikasi.hasil-tes')->with($tipe, $pesan);
    }

    /**
     * Loloskan batch (terpilih) peserta yang tidak lulus tes
     */
    public function loloskanBatch(Request $request): RedirectResponse
    {
        $request->validate(['sesi_ids' => 'required|string']);

        $admin = auth('pengguna')->user();
        $sesiIds = array_filter(explode(',', $request->sesi_ids));

        if (empty($sesiIds)) {
            return redirect()->route('admin.verifikasi.hasil-tes')
                ->with('error', 'Tidak ada peserta yang dipilih.');
        }

        $count = 0;
        foreach ($sesiIds as $sesiId) {
            $sesi = \App\Models\SesiTes::with('peserta')->find($sesiId);
            if (!$sesi || !$sesi->peserta) {
                continue;
            }

            $sesi->update([
                'status_verifikasi_tes' => 'diloloskan',
                'catatan_verifikasi' => $request->catatan ?? 'Diloloskan batch oleh admin',
                'diverifikasi_oleh' => $admin->id,
                'diverifikasi_pada' => now(),
            ]);

            $this->cekDanSelesaikanTahapTes($sesi->peserta, $admin);
            $count++;
        }

        return redirect()->route('admin.verifikasi.hasil-tes')
            ->with('success', "{$count} peserta berhasil diloloskan.");
    }

    /**
     * Loloskan semua peserta yang menunggu verifikasi
     */
    public function loloskanSemua(Request $request): RedirectResponse
    {
        $admin = auth('pengguna')->user();

        $sesiMenunggu = SesiTes::with('peserta')
            ->whereIn('status', ['selesai', 'timeout'])
            ->where(function ($q) {
                $q->where('status_verifikasi_tes', 'menunggu')
                  ->orWhereNull('status_verifikasi_tes');
            })
            ->whereHas('peserta')
            ->whereHas('tes', function ($q) {
                $q->whereColumn('sesi_tes.nilai', '<', 'tes.nilai_lulus');
            })
            ->get();

        if ($sesiMenunggu->isEmpty()) {
            return redirect()->route('admin.verifikasi.hasil-tes')
                ->with('error', 'Tidak ada peserta yang menunggu verifikasi.');
        }

        $count = 0;
        foreach ($sesiMenunggu as $sesi) {
            if (!$sesi->peserta) {
                continue;
            }

            $sesi->update([
                'status_verifikasi_tes' => 'diloloskan',
                'catatan_verifikasi' => $request->catatan ?? 'Diloloskan semua oleh admin',
                'diverifikasi_oleh' => $admin->id,
                'diverifikasi_pada' => now(),
            ]);

            $this->cekDanSelesaikanTahapTes($sesi->peserta, $admin);
            $count++;
        }

        return redirect()->route('admin.verifikasi.hasil-tes')
            ->with('success', "{$count} peserta berhasil diloloskan.");
    }

    /**
     * Ulangi batch (terpilih) tes peserta
     */
    public function ulangiBatch(Request $request): RedirectResponse
    {
        $request->validate([
            'sesi_ids' => 'required|string',
            'alasan' => 'required|string|max:500',
        ]);

        $sesiIds = array_filter(explode(',', $request->sesi_ids));

        if (empty($sesiIds)) {
            return redirect()->route('admin.verifikasi.hasil-tes')
                ->with('error', 'Tidak ada peserta yang dipilih.');
        }

        $count = 0;

        foreach ($sesiIds as $sesiId) {
            $sesi = \App\Models\SesiTes::find($sesiId);
            if (!$sesi) continue;

            // Hapus sesi tes sehingga peserta bisa mengulang
            $sesi->jawabanPeserta()->delete();
            $sesi->delete();

            $count++;
        }

        return redirect()->route('admin.verifikasi.hasil-tes')
            ->with('success', "{$count} sesi tes berhasil dihapus. Peserta dapat mengulang tes.");
    }

    /**
     * Halaman verifikasi kelulusan (Tahap 7)
     */
    public function kelulusan(): View
    {
        // Ambil peserta yang sudah di tahap 7 (menunggu keputusan, lulus, atau tidak lulus)
        $peserta = Peserta::with(['tahapanSpmb', 'formulirSpmb'])
            ->whereHas('tahapanSpmb', fn($q) => $q->where('tahap_saat_ini', 7))
            ->latest()
            ->get();

        // Statistik
        $statistik = [
            'total' => $peserta->count(),
            'menunggu' => $peserta->filter(fn($p) => blank($p->tahapanSpmb?->status_kelulusan) || $p->tahapanSpmb?->status_kelulusan === 'menunggu')->count(),
            'lulus' => $peserta->filter(fn($p) => $p->tahapanSpmb?->status_kelulusan === 'lulus')->count(),
            'tidak_lulus' => $peserta->filter(fn($p) => $p->tahapanSpmb?->status_kelulusan === 'tidak_lulus')->count(),
        ];

        // Ambil pengaturan kelulusan
        $pengaturanService = app(\App\Services\PengaturanService::class);
        $pengaturanKelulusan = $pengaturanService->ambilPengaturanKelulusan();

        // SK dibatasi pada periode yang sedang aktif agar tidak tercampur antar tahun ajaran
        $periode = app(\App\Services\PeriodeContextService::class);
        $periodeAktifId = $periode->tahunAjaranId();
        $periodeLabel = $periode->label();

        $jalurAktif = app(\App\Services\JalurContextService::class)->jenis();
        $skGelombang = $pengaturanService->ambilSuratKelulusanGelombang($periodeAktifId, $jalurAktif);
        $skGelombangById = collect($skGelombang)->keyBy('id')->all();

        // Untuk membedakan "belum ada SK sama sekali" vs "ada, tapi bukan periode ini"
        $skSemuaPeriode = $pengaturanService->ambilSuratKelulusanGelombang(null, $jalurAktif);

        return view('admin.verifikasi.kelulusan', compact(
            'peserta', 'statistik', 'pengaturanKelulusan',
            'skGelombang', 'skGelombangById', 'skSemuaPeriode',
            'periodeAktifId', 'periodeLabel'
        ));
    }

    /**
     * Luluskan peserta
     */
    public function luluskanPeserta(Request $request, Peserta $peserta): RedirectResponse
    {
        $this->pastikanSiapKeputusanKelulusan($peserta);
        $skGelombangId = $this->validasiSkGelombangKelulusan($request, $peserta);
        $this->terapkanKelulusan($peserta, 'lulus', $skGelombangId);

        $this->catatLog(
            'kelulusan.loloskan',
            LogAktivitas::KAT_KELULUSAN,
            "Menetapkan {$peserta->nama} LULUS SPMB" . ($this->namaSk($skGelombangId) ? " dengan SK {$this->namaSk($skGelombangId)}" : ''),
            $peserta,
            ['sk_gelombang_id' => $skGelombangId, 'sk_nama' => $this->namaSk($skGelombangId)],
            $peserta->tahun_ajaran_id,
        );

        return redirect()->route('admin.verifikasi.kelulusan')
            ->with('success', "Peserta {$peserta->nama} berhasil diluluskan.");
    }

    /**
     * Tidak luluskan peserta
     */
    public function tidakLuluskanPeserta(Request $request, Peserta $peserta): RedirectResponse
    {
        $this->pastikanSiapKeputusanKelulusan($peserta);
        $this->terapkanKelulusan($peserta, 'tidak_lulus');

        $this->catatLog(
            'kelulusan.tidak_lulus',
            LogAktivitas::KAT_KELULUSAN,
            "Menetapkan {$peserta->nama} TIDAK LULUS SPMB",
            $peserta,
            tahunAjaranId: $peserta->tahun_ajaran_id,
        );

        return redirect()->route('admin.verifikasi.kelulusan')
            ->with('success', "Peserta {$peserta->nama} ditandai tidak lulus.");
    }

    /**
     * Luluskan semua peserta yang menunggu
     */
    public function luluskanSemua(Request $request): RedirectResponse
    {
        $skGelombangId = $this->validasiSkGelombangKelulusan($request);
        $pesertaMenunggu = Peserta::whereHas('tahapanSpmb', function ($q) {
            $q->where('tahap_saat_ini', 7)
                ->where('tahap_6_selesai', true)
                ->where(function ($q2) {
                    $q2->whereNull('status_kelulusan')
                        ->orWhere('status_kelulusan', '')
                        ->orWhere('status_kelulusan', 'menunggu');
                });
        })->get();

        $count = $pesertaMenunggu->filter(fn($p) => $this->terapkanKelulusan($p, 'lulus', $skGelombangId))->count();

        $this->catatLog(
            'kelulusan.loloskan_semua',
            LogAktivitas::KAT_KELULUSAN,
            "Meluluskan {$count} peserta sekaligus" . ($this->namaSk($skGelombangId) ? " dengan SK {$this->namaSk($skGelombangId)}" : ''),
            data: [
                'jumlah' => $count,
                'sk_gelombang_id' => $skGelombangId,
                'sk_nama' => $this->namaSk($skGelombangId),
                'peserta' => $pesertaMenunggu->pluck('nama')->take(50)->all(),
            ],
        );

        return redirect()->route('admin.verifikasi.kelulusan')
            ->with('success', "{$count} peserta berhasil diluluskan.");
    }

    /**
     * Luluskan batch peserta
     */
    public function luluskanBatchKelulusan(Request $request): RedirectResponse
    {
        $request->validate(['peserta_ids' => 'required|string']);
        $skGelombangId = $this->validasiSkGelombangKelulusan($request);

        $pesertaIds = array_filter(explode(',', $request->peserta_ids));

        if (empty($pesertaIds)) {
            return redirect()->route('admin.verifikasi.kelulusan')
                ->with('error', 'Tidak ada peserta yang dipilih.');
        }

        $count = 0;
        $namaTerpilih = [];
        $alasanDilewati = [];
        foreach ($pesertaIds as $pesertaId) {
            $peserta = Peserta::find($pesertaId);
            $alasan = $peserta ? $this->alasanBelumSiapKeputusanKelulusan($peserta->tahapanSpmb) : 'Peserta tidak ditemukan.';
            if ($alasan) {
                $alasanDilewati[] = $alasan;
                continue;
            }

            if ($this->terapkanKelulusan($peserta, 'lulus', $skGelombangId)) {
                $count++;
                $namaTerpilih[] = $peserta->nama;
            }
        }

        $this->catatLog(
            'kelulusan.loloskan_terpilih',
            LogAktivitas::KAT_KELULUSAN,
            "Meluluskan {$count} peserta terpilih" . ($this->namaSk($skGelombangId) ? " dengan SK {$this->namaSk($skGelombangId)}" : ''),
            data: [
                'jumlah' => $count,
                'sk_gelombang_id' => $skGelombangId,
                'sk_nama' => $this->namaSk($skGelombangId),
                'peserta' => array_slice($namaTerpilih, 0, 50),
            ],
        );

        return redirect()->route('admin.verifikasi.kelulusan')
            ->with('success', "{$count} peserta berhasil diluluskan.")
            ->with('warning', $this->ringkasanPesertaDilewati($alasanDilewati));
    }

    /**
     * Tidak luluskan batch peserta
     */
    public function tidakLulusBatch(Request $request): RedirectResponse
    {
        $request->validate(['peserta_ids' => 'required|string']);

        $pesertaIds = array_filter(explode(',', $request->peserta_ids));

        if (empty($pesertaIds)) {
            return redirect()->route('admin.verifikasi.kelulusan')
                ->with('error', 'Tidak ada peserta yang dipilih.');
        }

        $count = 0;
        $alasanDilewati = [];
        foreach ($pesertaIds as $pesertaId) {
            $peserta = Peserta::find($pesertaId);
            $alasan = $peserta ? $this->alasanBelumSiapKeputusanKelulusan($peserta->tahapanSpmb) : 'Peserta tidak ditemukan.';
            if ($alasan) {
                $alasanDilewati[] = $alasan;
                continue;
            }

            if ($this->terapkanKelulusan($peserta, 'tidak_lulus')) $count++;
        }

        return redirect()->route('admin.verifikasi.kelulusan')
            ->with('success', "{$count} peserta ditandai tidak lulus.")
            ->with('warning', $this->ringkasanPesertaDilewati($alasanDilewati));
    }

    /**
     * Halaman history/detail lengkap peserta
     */
    public function historyPeserta(Peserta $peserta): View
    {
        $peserta->load([
            'tahapanSpmb',
            'formulirSpmb',
            'pembayaran' => fn ($query) => $query->orderByDesc('id'),
            'sesiTes.tes',
            'wawancara',
        ]);

        return view('admin.verifikasi.history-peserta', compact('peserta'));
    }

    /**
     * Export data peserta lengkap ke workbook Excel berformat.
     */
    public function eksporPesertaXlsx(Request $request)
    {
        $filter = $request->only(['tahap', 'cari']);

        $peserta = Peserta::with([
            'tahapanSpmb', 'formulirSpmb', 'pembayaran', 'sesiTes.tes', 'wawancara',
            'tahunAjaran', 'gelombangPendaftaran',
        ])
            ->when(!empty($filter['tahap']), function ($q) use ($filter) {
                $q->whereHas('tahapanSpmb', fn($t) => $t->where('tahap_saat_ini', $filter['tahap']));
            })
            ->when(!empty($filter['cari']), function ($q) use ($filter) {
                $q->where(function ($query) use ($filter) {
                    $query->where('nama', 'like', "%{$filter['cari']}%")
                        ->orWhere('nomor_pendaftaran', 'like', "%{$filter['cari']}%");
                });
            })
            ->latest()
            ->get();

        $tahapLabel = !empty($filter['tahap']) ? '-tahap' . $filter['tahap'] : '';
        $filename = 'data-peserta-spmb' . $tahapLabel . '-' . date('Y-m-d-His') . '.xlsx';

        return app(PesertaExportService::class)->download($peserta, $filename);
    }

    /**
     * Export data peserta lengkap ke Excel/CSV
     */
    public function eksporPeserta(Request $request)
    {
        $filter = $request->only(['tahap', 'cari']);

        $peserta = Peserta::with(['tahapanSpmb', 'formulirSpmb', 'pembayaran', 'sesiTes.tes', 'wawancara'])
            ->when(!empty($filter['tahap']), function ($q) use ($filter) {
                $q->whereHas('tahapanSpmb', fn($t) => $t->where('tahap_saat_ini', $filter['tahap']));
            })
            ->when(!empty($filter['cari']), function ($q) use ($filter) {
                $q->where(function ($query) use ($filter) {
                    $query->where('nama', 'like', "%{$filter['cari']}%")
                          ->orWhere('nomor_pendaftaran', 'like', "%{$filter['cari']}%");
                });
            })
            ->latest()
            ->get();

        $tahapLabel = !empty($filter['tahap']) ? '-tahap' . $filter['tahap'] : '';
        $filename = 'data-peserta-spmb' . $tahapLabel . '-' . date('Y-m-d-His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];

        $columns = [
            'No', 'No Pendaftaran', 'Nama', 'Email', 'Telepon', 'Tahap Saat Ini', 'Status Kelulusan',
            // Data Formulir
            'Nama Lengkap', 'Tempat Lahir', 'Tanggal Lahir', 'Jenis Kelamin', 'NISN', 'Asal Sekolah',
            'Nama Ayah', 'Nama Ibu', 'Pekerjaan Ayah', 'Pekerjaan Ibu',
            'Telepon Ayah', 'Telepon Ibu', 'Alamat Kelurahan', 'Alamat Kecamatan', 'Alamat Kota', 'Alamat Provinsi',
            'Kelompok', 'Desa', 'Daerah',
            'Status Formulir', 'File KK', 'File Akta', 'File Ijazah', 'File BPJS', 'File KTP Ayah', 'File KTP Ibu',
            // Pembayaran
            'Status Bayar Formulir', 'Tgl Bayar Formulir', 'Status Pelunasan', 'Tgl Pelunasan', 'Nominal Pelunasan',
            // Tes
            'Nilai Tes', 'Status Tes', 'Tgl Tes',
            // Wawancara
            'Tgl Wawancara Ortu', 'Interviewer Ortu', 'Tgl Wawancara Siswa', 'Interviewer Siswa',
            'Hasil Wawancara', 'Catatan Wawancara',
            // Tanggal
            'Tanggal Daftar'
        ];

        $tahapanLabel = [
            1 => 'Daftar', 2 => 'Formulir', 3 => 'Bayar Formulir', 4 => 'Tes Online',
            5 => 'Wawancara', 6 => 'Pelunasan', 7 => 'Kelulusan'
        ];

        $callback = function() use ($peserta, $columns, $tahapanLabel) {
            $file = fopen('php://output', 'w');
            // BOM for UTF-8
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($file, $columns, ';');

            $no = 1;
            foreach ($peserta as $p) {
                $f = $p->formulirSpmb;
                $bayarFormulir = $p->pembayaran->where('jenis', 'formulir')->first();
                $pelunasan = $p->pembayaran->where('jenis', 'pertama')->first();
                $sesiTes = $p->sesiTes->whereIn('status', ['selesai', 'timeout'])->first();
                $w = $p->wawancara;
                $tahap = $p->tahapanSpmb?->tahap_saat_ini ?? 1;

                fputcsv($file, [
                    $no++,
                    $p->nomor_pendaftaran ?? '-',
                    $p->nama ?? '-',
                    $p->email ?? '-',
                    $p->telepon ?? '-',
                    $tahapanLabel[$tahap] ?? $tahap,
                    ucfirst($p->tahapanSpmb?->status_kelulusan ?? 'menunggu'),
                    // Data Formulir
                    $f?->nama_lengkap ?? '-',
                    $f?->tempat_lahir ?? '-',
                    $f?->tanggal_lahir?->format('d/m/Y') ?? '-',
                    $f?->jenis_kelamin === 'L' ? 'Laki-laki' : ($f?->jenis_kelamin === 'P' ? 'Perempuan' : '-'),
                    $f?->nisn ?? '-',
                    $f?->asal_sekolah ?? '-',
                    $f?->nama_ayah ?? '-',
                    $f?->nama_ibu ?? '-',
                    $f?->pekerjaan_ayah ?? '-',
                    $f?->pekerjaan_ibu ?? '-',
                    $f?->telepon_ayah ?? '-',
                    $f?->telepon_ibu ?? '-',
                    $f?->alamat_kelurahan ?? '-',
                    $f?->alamat_kecamatan ?? '-',
                    $f?->alamat_kota ?? '-',
                    $f?->alamat_provinsi ?? '-',
                    $f?->kelompok ?? '-',
                    $f?->desa ?? '-',
                    $f?->daerah ?? '-',
                    ucfirst($f?->status_verifikasi ?? '-'),
                    $f?->file_kk ? 'Ada' : 'Tidak Ada',
                    $f?->file_akta ? 'Ada' : 'Tidak Ada',
                    $f?->file_ijazah ? 'Ada' : 'Tidak Ada',
                    $f?->file_bpjs ? 'Ada' : 'Tidak Ada',
                    $f?->file_ktp_ayah ? 'Ada' : 'Tidak Ada',
                    $f?->file_ktp_ibu ? 'Ada' : 'Tidak Ada',
                    // Pembayaran
                    ucfirst($bayarFormulir?->status ?? '-'),
                    $bayarFormulir?->diverifikasi_pada?->format('d/m/Y') ?? '-',
                    ucfirst($pelunasan?->status ?? '-'),
                    $pelunasan?->diverifikasi_pada?->format('d/m/Y') ?? '-',
                    $pelunasan?->nominal ? 'Rp ' . number_format($pelunasan->nominal, 0, ',', '.') : '-',
                    // Tes
                    $sesiTes ? number_format($sesiTes->nilai, 1) : '-',
                    ucfirst($sesiTes?->status ?? '-'),
                    $sesiTes?->created_at?->format('d/m/Y H:i') ?? '-',
                    // Wawancara
                    $w?->tanggal_wawancara_ortu?->format('d/m/Y') ?? $w?->tanggal_wawancara?->format('d/m/Y') ?? '-',
                    $w?->interviewer_ortu ?? $w?->nama_interviewer ?? '-',
                    $w?->tanggal_wawancara_siswa?->format('d/m/Y') ?? '-',
                    $w?->interviewer_siswa ?? '-',
                    $w?->hasil_wawancara === 'lulus' ? 'LULUS' : ($w?->hasil_wawancara === 'tidak_lulus' ? 'TIDAK LULUS' : ($w?->hasil_wawancara === 'menunggu' ? 'MENUNGGU' : '-')),
                    $w?->catatan_interviewer ?? '-',
                    // Tanggal
                    $p->created_at?->format('d/m/Y H:i') ?? '-',
                ], ';');
            }
            fclose($file);
        };

        return Response::stream($callback, 200, $headers);
    }

    /**
     * Halaman verifikasi wawancara (Tahap 5)
     */
    public function wawancara(): View
    {
        // Ambil peserta yang sudah di tahap 5 (sudah lulus tes)
        $peserta = Peserta::with(['tahapanSpmb', 'formulirSpmb', 'wawancara'])
            ->whereHas('tahapanSpmb', fn($q) => $q->where('tahap_saat_ini', 5))
            ->latest()
            ->paginate($this->perPage(request(), 20));

        // Statistik — Wawancara disaring lewat whereHas('peserta') agar ikut
        // ter-scope periode & jalur pendaftaran aktif.
        $statistik = [
            'menunggu' => Peserta::whereHas('tahapanSpmb', fn($q) => $q->where('tahap_saat_ini', 5))
                ->whereDoesntHave('wawancara')
                ->count(),
            'sudah_wawancara' => \App\Models\Wawancara::where('hasil_wawancara', '!=', 'menunggu')->whereHas('peserta')->count(),
            'lulus' => \App\Models\Wawancara::where('hasil_wawancara', 'lulus')->whereHas('peserta')->count(),
            'tidak_lulus' => \App\Models\Wawancara::where('hasil_wawancara', 'tidak_lulus')->whereHas('peserta')->count(),
        ];

        return view('admin.verifikasi.wawancara', compact('peserta', 'statistik'));
    }

    /**
     * Form input wawancara peserta
     */
    public function formWawancara(Peserta $peserta): View
    {
        $peserta->load(['formulirSpmb', 'wawancara']);

        $pertanyaanOrtu = \App\Models\Wawancara::pertanyaanOrtu();
        $pertanyaanSiswa = \App\Models\Wawancara::pertanyaanSiswa();
        $spSiswaPoin = \App\Models\Wawancara::suratPernyataanSiswaPoin();
        $spOrtuPoin = \App\Models\Wawancara::suratPernyataanOrtuPoin();
        $daftarBerkas = \App\Models\Wawancara::daftarBerkas();
        $whatsappDrafts = app(\App\Services\WhatsAppWawancaraService::class)->draftsFor($peserta);

        return view('admin.verifikasi.form-wawancara', compact(
            'peserta',
            'pertanyaanOrtu',
            'pertanyaanSiswa',
            'spSiswaPoin',
            'spOrtuPoin',
            'daftarBerkas',
            'whatsappDrafts'
        ));
    }

    /**
     * Cetak surat pernyataan peserta (printable)
     */
    public function cetakSuratPernyataan(Peserta $peserta): View
    {
        $peserta->load(['formulirSpmb', 'wawancara']);
        $spSiswaPoin = \App\Models\Wawancara::suratPernyataanSiswaPoin();
        $spOrtuPoin = \App\Models\Wawancara::suratPernyataanOrtuPoin();
        return view('admin.verifikasi.cetak-surat-pernyataan', compact('peserta', 'spSiswaPoin', 'spOrtuPoin'));
    }

    /**
     * Download surat pernyataan peserta sebagai PDF
     */
    public function downloadSuratPernyataanPdf(Peserta $peserta)
    {
        $peserta->load(['formulirSpmb', 'wawancara']);
        $spSiswaPoin = \App\Models\Wawancara::suratPernyataanSiswaPoin();
        $spOrtuPoin = \App\Models\Wawancara::suratPernyataanOrtuPoin();

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('admin.verifikasi.cetak-surat-pernyataan', [
            'peserta' => $peserta,
            'isPdf' => true,
            'spSiswaPoin' => $spSiswaPoin,
            'spOrtuPoin' => $spOrtuPoin,
        ]);

        $pdf->setPaper('a4', 'portrait');

        $namaFile = 'Surat-Pernyataan-' . str_replace(' ', '-', $peserta->nama) . '.pdf';

        return $pdf->download($namaFile);
    }

    /**
     * Simpan hasil wawancara
     */
    public function simpanWawancara(Request $request, Peserta $peserta): RedirectResponse
    {
        $request->validate([
            'kelompok' => 'nullable|string|max:100',
            // Wawancara Ortu
            'tanggal_wawancara_ortu' => 'nullable|date',
            'interviewer_ortu' => 'nullable|string|max:255',
            'jawaban_ortu' => 'nullable|array',
            'file_pertanyaan_ortu_manual' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'catatan_ortu' => 'nullable|string|max:2000',
            // Wawancara Siswa
            'tanggal_wawancara_siswa' => 'nullable|date',
            'interviewer_siswa' => 'nullable|string|max:255',
            'jawaban_siswa' => 'nullable|array',
            'file_pertanyaan_siswa_manual' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'catatan_siswa' => 'nullable|string|max:2000',
            // Surat Pernyataan manual
            'surat_pernyataan_siswa' => 'nullable|array',
            'surat_pernyataan_ortu' => 'nullable|array',
            'file_surat_pernyataan_manual' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'tanda_tangan_peserta_upload' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'tanda_tangan_ortu_upload' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            // Verifikasi
            'verifikasi_berkas' => 'nullable|array',
            'catatan_interviewer' => 'nullable|string|max:2000',
            'hasil_wawancara' => 'required|in:lulus,tidak_lulus,menunggu',
        ]);

        $admin = auth('pengguna')->user();
        $wawancaraSaatIni = \App\Models\Wawancara::firstOrNew(['peserta_id' => $peserta->id]);
        $suratPernyataanSiswa = $this->siapkanDataSuratPernyataan(
            $request->input('surat_pernyataan_siswa', []),
            $wawancaraSaatIni->surat_pernyataan_siswa ?? []
        );
        $suratPernyataanOrtu = $this->siapkanDataSuratPernyataan(
            $request->input('surat_pernyataan_ortu', []),
            $wawancaraSaatIni->surat_pernyataan_ortu ?? []
        );
        $jawabanOrtu = $this->siapkanJawabanWawancaraManual(
            $request->input('jawaban_ortu', []),
            $wawancaraSaatIni->jawaban_ortu ?? [],
            $request,
            'file_pertanyaan_ortu_manual',
            'wawancara/manual/pertanyaan-ortu'
        );
        $jawabanSiswa = $this->siapkanJawabanWawancaraManual(
            $request->input('jawaban_siswa', []),
            $wawancaraSaatIni->jawaban_siswa ?? [],
            $request,
            'file_pertanyaan_siswa_manual',
            'wawancara/manual/pertanyaan-siswa'
        );

        if ($request->hasFile('file_surat_pernyataan_manual')) {
            if (!$suratPernyataanSiswa) {
                $suratPernyataanSiswa = [
                    'setuju' => '1',
                    'tanggal_surat' => ($wawancaraSaatIni->surat_pernyataan_siswa['tanggal_surat'] ?? now()->toDateString()),
                ];
            }

            $suratPernyataanSiswa['_file_manual'] = $request->file('file_surat_pernyataan_manual')
                ->store('wawancara/manual/surat-pernyataan', 'public');
        } elseif (!empty($wawancaraSaatIni->surat_pernyataan_siswa['_file_manual'])) {
            $suratPernyataanSiswa['_file_manual'] = $wawancaraSaatIni->surat_pernyataan_siswa['_file_manual'];
        }

        $data = [
            'kelompok' => $request->kelompok,
            // Wawancara Ortu
            'tanggal_wawancara_ortu' => $request->tanggal_wawancara_ortu,
            'interviewer_ortu' => $request->interviewer_ortu,
            'jawaban_ortu' => $jawabanOrtu,
            'catatan_ortu' => $request->catatan_ortu,
            // Wawancara Siswa
            'tanggal_wawancara_siswa' => $request->tanggal_wawancara_siswa,
            'interviewer_siswa' => $request->interviewer_siswa,
            'jawaban_siswa' => $jawabanSiswa,
            'catatan_siswa' => $request->catatan_siswa,
            // Surat Pernyataan
            'surat_pernyataan_siswa' => $suratPernyataanSiswa,
            'surat_pernyataan_ortu' => $suratPernyataanOrtu,
            // Verifikasi
            'verifikasi_berkas' => $request->verifikasi_berkas ?? [],
            'catatan_interviewer' => $request->catatan_interviewer,
            'hasil_wawancara' => $request->hasil_wawancara,
            'diverifikasi_oleh' => $admin->id,
            'diverifikasi_pada' => now(),
            // Backward compatibility - set tanggal_wawancara dari salah satu
            'tanggal_wawancara' => $request->tanggal_wawancara_ortu ?? $request->tanggal_wawancara_siswa,
            'nama_interviewer' => $request->interviewer_ortu ?? $request->interviewer_siswa,
        ];

        if (!$wawancaraSaatIni->diisi_peserta_pada && ($suratPernyataanSiswa || $suratPernyataanOrtu || $jawabanOrtu || $jawabanSiswa)) {
            $data['diisi_peserta_pada'] = now();
        }

        if ($request->hasFile('tanda_tangan_peserta_upload')) {
            $data['tanda_tangan_peserta'] = $this->ubahFileTandaTanganMenjadiDataUrl($request->file('tanda_tangan_peserta_upload'));
        }

        if ($request->hasFile('tanda_tangan_ortu_upload')) {
            $data['tanda_tangan_ortu'] = $this->ubahFileTandaTanganMenjadiDataUrl($request->file('tanda_tangan_ortu_upload'));
        }

        $wawancara = \App\Models\Wawancara::updateOrCreate(
            ['peserta_id' => $peserta->id],
            $data
        );

        // Jika lulus wawancara, selesaikan tahap 5
        if ($request->hasil_wawancara === 'lulus') {
            app(\App\Services\SpmbService::class)->selesaikanTahapan($peserta, 5, $admin->id);
        }

        return redirect()->route('admin.verifikasi.wawancara')
            ->with('success', "Hasil wawancara untuk {$peserta->nama} berhasil disimpan.");
    }

    /**
     * Cetak form wawancara (kosong untuk diisi manual)
     */
    public function cetakFormWawancara(Peserta $peserta): View
    {
        $peserta->load(['formulirSpmb']);

        $pertanyaanOrtu = \App\Models\Wawancara::pertanyaanOrtu();
        $pertanyaanSiswa = \App\Models\Wawancara::pertanyaanSiswa();

        return view('admin.verifikasi.cetak-form-wawancara', compact(
            'peserta',
            'pertanyaanOrtu',
            'pertanyaanSiswa'
        ));
    }

    /**
     * Loloskan wawancara peserta
     */
    public function loloskanWawancara(Peserta $peserta): RedirectResponse
    {
        $admin = auth('pengguna')->user();

        $wawancara = \App\Models\Wawancara::firstOrCreate(
            ['peserta_id' => $peserta->id],
            ['tanggal_wawancara' => now()]
        );

        $wawancara->update([
            'hasil_wawancara' => 'lulus',
            'diverifikasi_oleh' => $admin->id,
            'diverifikasi_pada' => now(),
        ]);

        // Selesaikan tahap 5
        app(\App\Services\SpmbService::class)->selesaikanTahapan($peserta, 5, $admin->id);

        $this->catatLog(
            'wawancara.loloskan',
            LogAktivitas::KAT_WAWANCARA,
            "Meluluskan wawancara {$peserta->nama} — Tahap 6 (pembayaran pertama) terbuka",
            $peserta,
            tahunAjaranId: $peserta->tahun_ajaran_id,
        );

        return redirect()->route('admin.verifikasi.wawancara')
            ->with('success', "Peserta {$peserta->nama} lulus wawancara dan lanjut ke tahap berikutnya.");
    }

    /**
     * Tidak loloskan wawancara peserta
     */
    public function tidakLolosWawancara(Request $request, Peserta $peserta): RedirectResponse
    {
        $admin = auth('pengguna')->user();

        $wawancara = $peserta->wawancara;
        if ($wawancara) {
            $wawancara->update([
                'hasil_wawancara' => 'tidak_lulus',
                'catatan_interviewer' => $request->catatan ?? $wawancara->catatan_interviewer,
                'diverifikasi_oleh' => $admin->id,
                'diverifikasi_pada' => now(),
            ]);
        }

        $this->catatLog(
            'wawancara.tidak_lulus',
            LogAktivitas::KAT_WAWANCARA,
            "Menandai {$peserta->nama} TIDAK LULUS wawancara",
            $peserta,
            ['catatan' => $request->catatan],
            $peserta->tahun_ajaran_id,
        );

        return redirect()->route('admin.verifikasi.wawancara')
            ->with('success', "Peserta {$peserta->nama} tidak lulus wawancara.");
    }

    // =========================================================================
    // PRIVATE HELPERS
    // =========================================================================

    /**
     * Cek apakah semua tes peserta sudah lulus/diloloskan,
     * jika ya selesaikan tahap 4 (lanjut ke wawancara).
     * Mengembalikan true jika semua tes selesai.
     */
    private function cekDanSelesaikanTahapTes(Peserta $peserta, $admin): bool
    {
        $tesService = app(\App\Services\TesService::class);
        $tesTersedia = $tesService->ambilTesTersediaUntukPeserta($peserta);

        if ($tesTersedia->isEmpty()) {
            return false;
        }

        foreach ($tesTersedia as $tes) {
            $sesiTes = \App\Models\SesiTes::where('peserta_id', $peserta->id)
                ->where('tes_id', $tes->id)
                ->whereIn('status', ['selesai', 'timeout'])
                ->latest('id')
                ->first();

            if (!$sesiTes) {
                return false;
            }

            $lulus = $sesiTes->nilai >= $tes->nilai_lulus;
            $diloloskan = $sesiTes->status_verifikasi_tes === 'diloloskan';

            if (!$lulus && !$diloloskan) {
                return false;
            }
        }

        // Semua tes lulus, buka Tahap 5 untuk wawancara.
        $spmbService = app(\App\Services\SpmbService::class);
        $spmbService->selesaikanTahapan($peserta, 4, $admin->id);

        return true;
    }

    private function prosesSesiTesLulusOtomatis(): int
    {
        $admin = auth('pengguna')->user();

        $sesiLulus = SesiTes::with(['peserta', 'tes'])
            ->whereIn('status', ['selesai', 'timeout'])
            ->where(function ($q) {
                $q->where('status_verifikasi_tes', 'menunggu')
                    ->orWhereNull('status_verifikasi_tes');
            })
            ->whereHas('peserta')
            ->whereHas('tes', function ($q) {
                $q->whereColumn('sesi_tes.nilai', '>=', 'tes.nilai_lulus');
            })
            ->get();

        foreach ($sesiLulus as $sesi) {
            $sesi->update([
                'status_verifikasi_tes' => 'lulus_otomatis',
                'catatan_verifikasi' => 'Lulus otomatis karena nilai memenuhi batas minimal.',
                'diverifikasi_oleh' => $admin?->id,
                'diverifikasi_pada' => now(),
            ]);

            if ($sesi->peserta) {
                $this->cekDanSelesaikanTahapTes($sesi->peserta, $admin);
            }
        }

        return $sesiLulus->count();
    }

    /**
     * Bersihkan data surat pernyataan dan beri tanggal pembuatan stabil.
     */
    private function siapkanDataSuratPernyataan(array $input, ?array $existing = []): array
    {
        $data = [];

        foreach ($input as $key => $value) {
            $data[$key] = is_string($value) ? trim($value) : $value;
        }

        $adaIsi = collect($data)
            ->except(['setuju', 'tanggal_surat'])
            ->contains(fn($value) => filled($value));

        if (!$adaIsi) {
            return [];
        }

        $data['setuju'] = '1';
        $data['tanggal_surat'] = $data['tanggal_surat']
            ?? ($existing['tanggal_surat'] ?? now()->toDateString());

        return $data;
    }

    /**
     * Gabungkan jawaban manual dengan file scan/foto pendukung bila admin mengunggahnya.
     */
    private function siapkanJawabanWawancaraManual(array $input, ?array $existing, Request $request, string $fileInput, string $folder): array
    {
        $data = [];

        foreach ($input as $key => $value) {
            $data[$key] = is_string($value) ? trim($value) : $value;
        }

        if ($request->hasFile($fileInput)) {
            $data['_file_manual'] = $request->file($fileInput)->store($folder, 'public');
        } elseif (!empty($existing['_file_manual'])) {
            $data['_file_manual'] = $existing['_file_manual'];
        }

        return $data;
    }

    /**
     * Tanda tangan disimpan sebagai data URL agar tetap kompatibel dengan cetakan lama.
     */
    private function ubahFileTandaTanganMenjadiDataUrl(\Illuminate\Http\UploadedFile $file): string
    {
        return 'data:' . $file->getMimeType() . ';base64,' . base64_encode(file_get_contents($file->getRealPath()));
    }

    /**
     * Terapkan status kelulusan pada tahapan peserta.
     * Mengembalikan true jika berhasil, false jika tahapan tidak ditemukan.
     */
    private function alasanBelumSiapKeputusanKelulusan(?\App\Models\TahapanSpmb $tahapan): ?string
    {
        if (!$tahapan) {
            return 'Tahapan peserta belum tersedia. Lengkapi tahapan peserta terlebih dahulu.';
        }

        if ((int) $tahapan->tahap_saat_ini < 7) {
            return "Peserta masih berada di Tahap {$tahapan->tahap_saat_ini}. Selesaikan Tahap {$tahapan->tahap_saat_ini} terlebih dahulu sebelum menetapkan kelulusan.";
        }

        if (!$tahapan->tahap_6_selesai) {
            return 'Tahap 6 (pembayaran) peserta belum lunas/terverifikasi. Selesaikan Tahap 6 terlebih dahulu sebelum menetapkan kelulusan.';
        }

        return null;
    }

    private function pastikanSiapKeputusanKelulusan(Peserta $peserta): void
    {
        $peserta->loadMissing('tahapanSpmb');
        $alasan = $this->alasanBelumSiapKeputusanKelulusan($peserta->tahapanSpmb);

        if ($alasan) {
            throw \Illuminate\Validation\ValidationException::withMessages(['kelulusan' => $alasan]);
        }
    }

    private function ringkasanPesertaDilewati(array $alasanDilewati): ?string
    {
        if (empty($alasanDilewati)) {
            return null;
        }

        $ringkasan = collect($alasanDilewati)->countBy()->map(
            fn (int $jumlah, string $alasan) => "{$jumlah} peserta: {$alasan}"
        )->implode(' ');

        return 'Peserta yang dilewati — ' . $ringkasan;
    }

    private function terapkanKelulusan(Peserta $peserta, string $status, ?string $skGelombangId = null): bool
    {
        $tahapan = $peserta->tahapanSpmb;
        if ($this->alasanBelumSiapKeputusanKelulusan($tahapan)) {
            return false;
        }

        $data = [
            'status_kelulusan' => $status,
            'sk_gelombang_kelulusan' => $status === 'lulus' ? $skGelombangId : null,
        ];

        if ($status === 'lulus') {
            $data['tahap_saat_ini'] = 7;
            $data['tahap_7_selesai'] = true;
        }

        $tahapan->update($data);

        // LAPIS 3 — kursi dilepas bila peserta dinyatakan tidak lulus, sehingga
        // peserta waiting list teratas otomatis dipromosikan.
        $this->rekalkulasiKuota($peserta);

        return true;
    }

    /**
     * Nama SK gelombang dari id (untuk keterangan log).
     */
    private function namaSk(?string $skGelombangId): ?string
    {
        if (empty($skGelombangId)) {
            return null;
        }

        $sk = app(\App\Services\PengaturanService::class)->ambilSuratKelulusanUntukGelombang($skGelombangId);

        return $sk['nama'] ?? null;
    }

    /**
     * Validasi pilihan SK gelombang untuk status lulus.
     * SK dibatasi pada periode peserta agar tidak memakai SK tahun ajaran lain.
     */
    private function validasiSkGelombangKelulusan(Request $request, ?Peserta $peserta = null): ?string
    {
        $pengaturan = app(\App\Services\PengaturanService::class);
        $periodeId = $peserta?->tahun_ajaran_id
            ?? app(\App\Services\PeriodeContextService::class)->tahunAjaranId();

        $skGelombang = $pengaturan->ambilSuratKelulusanGelombang(
            $periodeId,
            app(\App\Services\JalurContextService::class)->jenis(),
        );

        if (empty($skGelombang)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'sk_gelombang_kelulusan' => 'Belum ada SK Kelulusan untuk periode peserta ini. Daftarkan SK-nya dulu di Pengaturan SPMB → Tahap 7 (Kelulusan).',
            ]);
        }

        $request->validate([
            'sk_gelombang_kelulusan' => 'required|string',
        ], [
            'sk_gelombang_kelulusan.required' => 'Pilih SK gelombang terlebih dahulu.',
        ]);

        $selected = $request->input('sk_gelombang_kelulusan');
        if (!collect($skGelombang)->contains('id', $selected)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'sk_gelombang_kelulusan' => 'SK yang dipilih tidak tersedia untuk periode peserta ini.',
            ]);
        }

        return $selected;
    }
}

<?php

namespace App\Http\Controllers\Peserta;

use App\Http\Controllers\Controller;
use App\Models\Pembayaran;
use App\Models\Peserta;
use App\Models\SesiTes;
use App\Services\SpmbService;
use App\Enums\TahapanSpmb as TahapanSpmbEnum;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DashboardSpmbController extends Controller
{
    public function __construct(
        private SpmbService $spmbService,
        private \App\Services\BiayaSpmbService $biayaSpmbService,
        private \App\Services\PengaturanService $pengaturanService,
    ) {}

    /**
     * Tampilkan dashboard SPMB peserta
     */
    public function index(): View
    {
        $peserta = Peserta::with(['tahunAjaran', 'tahapanSpmb', 'formulirSpmb', 'pembayaran' => fn ($query) => $query->orderByDesc('id'), 'wawancara', 'sesiTes' => function($q) {
            $q->whereIn('status', ['selesai', 'timeout'])->with('tes')->latest();
        }])->find(session('peserta_id'));
        $statusData = $this->spmbService->ambilStatusTahapan($peserta);
        
        $statusTahapan = $this->buildStatusTahapan($peserta);
        
        // Ambil semua sesi tes yang menunggu verifikasi (untuk menampilkan nama tes)
        $sesiTesList = $peserta->sesiTes->filter(function($sesi) {
            return $sesi->status === 'timeout' || in_array($sesi->status_verifikasi_tes, ['menunggu', 'ditolak']);
        });
        
        // Ambil sesi tes terakhir untuk backward compatibility
        $sesiTes = $peserta->sesiTes->first();
        $tesTahap4Items = $this->ambilTesBelumLengkap($peserta);
        $tesTahap4PerluUlang = collect($tesTahap4Items)->contains(fn (array $item) => ($item['status'] ?? null) === 'kerjakan_ulang');
        if ($tesTahap4PerluUlang) {
            $statusTahapan[3]['selesai'] = false;
            $statusTahapan[3]['aksi'] = 'Kerjakan Ulang';
            $statusTahapan[3]['alasan'] = 'Ada nilai tes di bawah minimum. Ulangi sampai semua nilai memenuhi batas minimal.';
            for ($tahap = 4; $tahap <= 6; $tahap++) {
                $statusTahapan[$tahap]['selesai'] = false;
                $statusTahapan[$tahap]['dibuka'] = false;
                $statusTahapan[$tahap]['alasan'] = 'Selesaikan ulang seluruh tes Tahap 4 terlebih dahulu.';
            }
        }

        $berkasBelumLengkap = $this->hitungBerkasBelumLengkap($peserta->formulirSpmb);
        $kelengkapanPascakelulusan = $this->buildKelengkapanPascakelulusan($peserta);
        $alurBayarDulu = $this->alurBayarDulu($peserta);
        $pembayaranFormulir = $peserta->pembayaran->firstWhere('jenis', 'formulir');

        // Daftar kontak Tim SPMB (untuk tombol "Kabari" saat formulir menunggu verifikasi)
        $pengaturanService = app(\App\Services\PengaturanService::class);
        $kontakTimSpmb = $pengaturanService->ambilKontakTimSpmb();
        $spmb = $pengaturanService->ambilSpmb();
        $whatsappSpmb = $spmb['whatsapp_spmb'] ?? '';
        $rincianBiaya = $this->biayaSpmbService->untukFormulir($spmb, $peserta->formulirSpmb);
        $ringkasanTahapEnam = app(\App\Services\TahapEnamPembayaranService::class)->ringkasan($peserta);

        return view('peserta.dashboard', [
            'peserta' => $peserta,
            'tahapan' => $peserta->tahapanSpmb,
            'tahapTampilanSaatIni' => $this->nomorTahapTampilan($peserta),
            'statusTahapan' => $statusTahapan,
            'tahap7Dibuka' => (bool) ($statusTahapan[7]['dibuka'] ?? false),
            'sesiTes' => $sesiTes,
            'sesiTesList' => $sesiTesList,
            'tesTahap4Items' => $tesTahap4Items,
            'berkasBelumLengkap' => $berkasBelumLengkap,
            'kelengkapanPascakelulusan' => $kelengkapanPascakelulusan,
            'alurBayarDulu' => $alurBayarDulu,
            'pembayaranFormulir' => $pembayaranFormulir,
            'kontakTimSpmb' => $kontakTimSpmb,
            'whatsappSpmb' => $whatsappSpmb,
            'spmb' => $spmb,
            'rincianBiaya' => $rincianBiaya,
            'ringkasanTahapEnam' => $ringkasanTahapEnam,
        ]);
    }

    /**
     * Ambil status tahapan untuk update real-time
     */
    public function ambilStatusTahapan(): JsonResponse
    {
        $peserta = Peserta::with('tahapanSpmb')->find(session('peserta_id'));
        $statusData = $this->spmbService->ambilStatusTahapan($peserta);
        
        return response()->json($statusData);
    }

    /**
     * Halaman konfirmasi diterima (Tahap 7)
     */
    public function konfirmasiDiterima(): View|RedirectResponse
    {
        $peserta = Peserta::with(['tahapanSpmb', 'formulirSpmb'])->find(session('peserta_id'));
        $pengaturanService = app(\App\Services\PengaturanService::class);

        $statusTahap7 = $peserta?->tahun_ajaran_id
            ? app(\App\Services\JadwalAlurService::class)->statusTahap(
                (int) $peserta->tahun_ajaran_id,
                $peserta->gelombang_pendaftaran_id ? (int) $peserta->gelombang_pendaftaran_id : null,
                7,
            )
            : $pengaturanService->statusAksesTahap(7);

        if (! ($statusTahap7['dibuka'] ?? true)) {
            return redirect()->route('peserta.dashboard')
                ->with('error', $statusTahap7['alasan'] ?? 'Pengumuman kelulusan belum dibuka.');
        }

        // Ambil status kelulusan
        $statusKelulusan = $peserta->tahapanSpmb?->status_kelulusan ?? 'menunggu';
        $tahap7Selesai = $peserta->tahapanSpmb?->tahap_7_selesai ?? false;
        
        // Cek apakah peserta sudah di tahap 6 atau 7 (sudah bisa melihat pengumuman)
        $tahapSaatIni = $peserta->tahapanSpmb?->tahap_saat_ini ?? 1;
        if ($tahapSaatIni < 6) {
            return redirect()->route('peserta.dashboard')
                ->with('error', 'Anda belum menyelesaikan tahapan sebelumnya');
        }
        
        // Ambil pengaturan kelulusan
        $pengaturanKelulusan = $pengaturanService->ambilPengaturanKelulusan();
        $pengaturanTahapan = $pengaturanService->ambilPengaturanTahapan();
        $branding = $pengaturanService->ambilBranding();
        $skKelulusan = $pengaturanService->ambilSuratKelulusanUntukGelombang(
            $peserta->tahapanSpmb?->sk_gelombang_kelulusan,
            $peserta->tahun_ajaran_id,
            $peserta->jenis_pendaftaran,
        );
        
        return view('peserta.konfirmasi-diterima', compact(
            'peserta', 
            'statusKelulusan', 
            'tahap7Selesai',
            'pengaturanKelulusan',
            'pengaturanTahapan',
            'branding',
            'skKelulusan'
        ));
    }

    /**
     * Download SK kelulusan dengan nama file per peserta.
     */
    public function downloadSuratKelulusan(): RedirectResponse|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $peserta = Peserta::with('tahapanSpmb')->find(session('peserta_id'));

        if (!$peserta || $peserta->tahapanSpmb?->status_kelulusan !== 'lulus' || !($peserta->tahapanSpmb?->tahap_7_selesai ?? false)) {
            return redirect()->route('peserta.dashboard')
                ->with('error', 'SK kelulusan belum tersedia.');
        }

        $pengaturanService = app(\App\Services\PengaturanService::class);
        $skKelulusan = $pengaturanService->ambilSuratKelulusanUntukGelombang(
            $peserta->tahapanSpmb?->sk_gelombang_kelulusan,
            $peserta->tahun_ajaran_id,
            $peserta->jenis_pendaftaran,
        );

        if (!$skKelulusan || empty($skKelulusan['file']) || !Storage::disk('public')->exists($skKelulusan['file'])) {
            return redirect()->route('peserta.konfirmasi-diterima')
                ->with('error', 'File SK kelulusan belum tersedia.');
        }

        $extension = pathinfo($skKelulusan['file'], PATHINFO_EXTENSION) ?: 'pdf';
        $namaPeserta = Str::upper(Str::slug($peserta->nama, '-')) ?: 'PESERTA';
        $filename = "SK-SPMB-SMAAFBS-{$namaPeserta}.{$extension}";

        return Storage::disk('public')->download($skKelulusan['file'], $filename);
    }

    /**
     * Halaman info wawancara (Tahap 5)
     */
    public function infoWawancara(): View|RedirectResponse
    {
        $peserta = Peserta::with(['tahapanSpmb', 'wawancara', 'formulirSpmb'])->find(session('peserta_id'));
        $pengaturanService = app(\App\Services\PengaturanService::class);
        $pengaturanTahapan = $pengaturanService->ambilPengaturanTahapan();
        
        // Peserta lulus final tetap boleh melengkapi data wawancara yang terlewat.
        if ((!$peserta->tahapanSpmb?->tahap_4_selesai || $this->tahap4PerluUlang($peserta)) && !$this->sudahLulusFinal($peserta)) {
            return redirect()->route('peserta.dashboard')
                ->with('error', 'Anda harus menyelesaikan tes online terlebih dahulu');
        }
        
        $infoWawancara = $pengaturanTahapan['tahap_5'] ?? [];
        $pertanyaanOrtu = \App\Models\Wawancara::pertanyaanOrtu();
        $pertanyaanSiswa = \App\Models\Wawancara::pertanyaanSiswa();
        $spSiswaPoin = \App\Models\Wawancara::suratPernyataanSiswaPoin();
        $spOrtuPoin = \App\Models\Wawancara::suratPernyataanOrtuPoin();
        $wawancara = $peserta->wawancara;
        $kelengkapanWawancara = $this->hitungKelengkapanWawancara($wawancara);

        // Data identitas surat pernyataan dibaca LANGSUNG dari formulir biodata
        // (tidak disalin), sehingga perubahan formulir otomatis ikut terpakai.
        $formulir = $peserta->formulirSpmb;
        $prefillWawancara = app(\App\Services\DataSuratPernyataanService::class)
            ->untukSurat($peserta, $formulir);

        // Kontak Tim SPMB untuk tombol "Tanya Jadwal Wawancara"
        $kontakTimSpmb = $pengaturanService->ambilKontakTimSpmb();
        
        return view('peserta.wawancara-info', compact(
            'peserta', 'infoWawancara', 'pertanyaanOrtu', 'pertanyaanSiswa',
            'spSiswaPoin', 'spOrtuPoin', 'wawancara', 'kelengkapanWawancara',
            'formulir', 'prefillWawancara', 'kontakTimSpmb'
        ));
    }

    /**
     * Susun nilai otomatis surat pernyataan dari data formulir biodata.
     * Delegasi ke DataSuratPernyataanService agar aturan pembacaan formulir
     * hanya ada di satu tempat (dipakai juga saat cetak & PDF).
     *
     * @return array{siswa: array<string,string>, ortu: array<string,string>}
     */
    private function siapkanPrefillWawancara(Peserta $peserta, ?\App\Models\FormulirSpmb $formulir): array
    {
        return app(\App\Services\DataSuratPernyataanService::class)
            ->dariFormulir($peserta, $formulir);
    }

    /**
     * Buang kolom identitas dari input surat pernyataan agar TIDAK tersimpan
     * sebagai salinan. Kolom tersebut selalu dibaca ulang dari formulir biodata,
     * jadi memperbaiki formulir otomatis memperbaiki surat & PDF-nya.
     *
     * @param  array<string,mixed>  $input
     * @param  'siswa'|'ortu'  $jenis
     * @return array<string,mixed>
     */
    private function buangKolomIkutFormulir(array $input, string $jenis): array
    {
        $kolom = app(\App\Services\DataSuratPernyataanService::class)
            ->kolomIkutFormulir()[$jenis] ?? [];

        foreach ($kolom as $k) {
            unset($input[$k]);
        }

        return $input;
    }

    /**
     * Simpan jawaban wawancara per step
     */
    public function simpanWawancara(Request $request): RedirectResponse
    {
        $peserta = Peserta::with(['tahapanSpmb', 'wawancara'])->find(session('peserta_id'));

        if ((!$peserta->tahapanSpmb?->tahap_4_selesai || $this->tahap4PerluUlang($peserta)) && !$this->sudahLulusFinal($peserta)) {
            return redirect()->route('peserta.dashboard')
                ->with('error', 'Anda harus menyelesaikan tes online terlebih dahulu');
        }

        $wawancara = $peserta->wawancara ?? new \App\Models\Wawancara(['peserta_id' => $peserta->id]);
        $step = (int) $request->input('step', 1);

        switch ($step) {
            case 1:
                $wawancara->jawaban_ortu = $request->input('jawaban_ortu', []);
                $msg = 'Jawaban orang tua berhasil disimpan.';
                break;
            case 2:
                $wawancara->jawaban_siswa = $request->input('jawaban_siswa', []);
                $msg = 'Jawaban siswa berhasil disimpan.';
                break;
            case 3:
                $suratSiswa = $request->input('sp_siswa', []);
                // Identitas TIDAK disalin — dibaca langsung dari formulir saat
                // ditampilkan/dicetak. Hanya persetujuan & tanggal yang disimpan.
                $suratSiswa = $this->buangKolomIkutFormulir($suratSiswa, 'siswa');
                $suratSiswa['tanggal_surat'] = $suratSiswa['tanggal_surat']
                    ?? ($wawancara->surat_pernyataan_siswa['tanggal_surat'] ?? now()->toDateString());
                $wawancara->surat_pernyataan_siswa = $suratSiswa;
                if ($request->filled('tanda_tangan_peserta')) {
                    $wawancara->tanda_tangan_peserta = $request->input('tanda_tangan_peserta');
                }
                $msg = 'Surat pernyataan siswa berhasil disimpan.';
                break;
            case 4:
                $request->validate([
                    'sp_ortu.nama_ki' => 'required|string|max:100',
                    'sp_ortu.no_hp_ki' => 'required|string|max:20',
                ]);
                $suratOrtu = $request->input('sp_ortu', []);
                // Identitas ikut formulir; data KI dan revisi sambung tetap disimpan di surat.
                $suratOrtu = $this->buangKolomIkutFormulir($suratOrtu, 'ortu');
                $suratOrtu['tanggal_surat'] = $suratOrtu['tanggal_surat']
                    ?? ($wawancara->surat_pernyataan_ortu['tanggal_surat'] ?? now()->toDateString());
                $wawancara->surat_pernyataan_ortu = $suratOrtu;
                if ($request->filled('tanda_tangan_ortu')) {
                    $wawancara->tanda_tangan_ortu = $request->input('tanda_tangan_ortu');
                }
                $msg = 'Surat pernyataan orangtua berhasil disimpan.';
                break;
            case 5:
                if ($request->hasFile('file_tes_pegon')) {
                    $path = $request->file('file_tes_pegon')->store('wawancara/pegon', 'public');
                    $wawancara->file_tes_pegon = $path;
                }
                $msg = 'Jawaban tes pegon berhasil diupload.';
                break;
            case 6:
                if ($request->hasFile('file_voice_quran')) {
                    $path = $request->file('file_voice_quran')->store('wawancara/voice', 'public');
                    $wawancara->file_voice_quran = $path;
                }
                $wawancara->surat_quran_random = $request->input('surat_quran_random');
                $msg = 'Rekaman bacaan Quran berhasil dikirim.';
                break;
            default:
                $msg = 'Data berhasil disimpan.';
        }

        $wawancara->diisi_peserta_pada = now();
        $wawancara->save();

        if ($this->wawancaraLengkap($wawancara)) {
            $spmbService = app(\App\Services\SpmbService::class);
            $spmbService->selesaikanTahapan($peserta, 5);
            $msg .= ' Semua data Tahap 5 lengkap. Tahap 6 sudah terbuka untuk upload bukti pembayaran.';
        }

        return redirect()->route('peserta.wawancara.info')
            ->with('success', $msg);
    }

    /**
     * Halaman pratinjau soal tes pegon (A4, bisa dicetak dari browser)
     */
    public function downloadTesPegon(): View
    {
        $peserta = Peserta::with('formulirSpmb')->find(session('peserta_id'));

        return view('peserta.tes-pegon', array_merge(
            ['peserta' => $peserta, 'teksPegon' => \App\Models\Wawancara::teksPegon()],
            $this->dataIsianPegon($peserta)
        ));
    }

    /**
     * Unduh soal tes pegon langsung sebagai PDF (tanpa harus lewat dialog cetak).
     */
    public function downloadTesPegonPdf()
    {
        $peserta = Peserta::with('formulirSpmb')->find(session('peserta_id'));

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('peserta.tes-pegon', array_merge(
            [
                'peserta' => $peserta,
                'teksPegon' => \App\Models\Wawancara::teksPegon(),
                'isPdf' => true,
            ],
            $this->dataIsianPegon($peserta)
        ));

        $pdf->setPaper('a4', 'portrait');

        $nama = Str::upper(Str::slug($peserta->nama ?? 'peserta', '-'));

        return $pdf->download("Soal-Tes-Pegon-{$nama}.pdf");
    }

    /**
     * Isian kepala soal pegon, diambil dari formulir biodata bila tersedia.
     *
     * @return array{kelompokDesa: string, noHp: string}
     */
    private function dataIsianPegon(?Peserta $peserta): array
    {
        $formulir = $peserta?->formulirSpmb;

        $kelompokDesa = collect([
            trim((string) ($formulir->kelompok ?? '')),
            trim((string) ($formulir->desa ?? '')),
        ])->filter()->implode(' / ');

        $noHp = trim((string) ($formulir->telepon ?? ''))
            ?: trim((string) ($peserta->telepon ?? ''));

        return [
            'kelompokDesa' => $kelompokDesa,
            'noHp' => $noHp,
        ];
    }

    /**
     * Download surat pernyataan sebagai PDF (peserta-facing)
     */
    public function downloadSuratPernyataanPdf()
    {
        $peserta = Peserta::with(['formulirSpmb', 'wawancara'])->find(session('peserta_id'));

        if (!$peserta->wawancara?->surat_pernyataan_siswa && !$peserta->wawancara?->surat_pernyataan_ortu) {
            return redirect()->route('peserta.wawancara.info')
                ->with('error', 'Surat pernyataan belum diisi.');
        }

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
     * Halaman cetak surat pernyataan (peserta-facing, printable)
     */
    public function cetakSuratPernyataan(): View|RedirectResponse
    {
        $peserta = Peserta::with(['formulirSpmb', 'wawancara'])->find(session('peserta_id'));

        if (!$peserta->wawancara?->surat_pernyataan_siswa && !$peserta->wawancara?->surat_pernyataan_ortu) {
            return redirect()->route('peserta.wawancara.info')
                ->with('error', 'Surat pernyataan belum diisi.');
        }

        $spSiswaPoin = \App\Models\Wawancara::suratPernyataanSiswaPoin();
        $spOrtuPoin = \App\Models\Wawancara::suratPernyataanOrtuPoin();

        return view('peserta.cetak-surat-pernyataan', compact('peserta', 'spSiswaPoin', 'spOrtuPoin'));
    }

    private function tahap4PerluUlang(Peserta $peserta): bool
    {
        return collect($this->ambilTesBelumLengkap($peserta))
            ->contains(fn (array $item) => ($item['status'] ?? null) === 'kerjakan_ulang');
    }

    /**
     * Build array status tahapan untuk view
     * Tampilan peserta menggabungkan pembayaran formulir ke Tahap 2.
     */
    private function buildStatusTahapan(Peserta $peserta): array
    {
        $tahapan = $peserta->tahapanSpmb;
        $pengaturanService = app(\App\Services\PengaturanService::class);
        $pengaturanTahapan = $pengaturanService->ambilPengaturanTahapan();
        
        $tahapConfig = [
            1 => ['internal' => 1, 'enum' => TahapanSpmbEnum::BUAT_AKUN, 'icon' => 'person-plus', 'route' => null, 'route_selesai' => null, 'aksi' => null],
            2 => ['internal' => 3, 'enum' => TahapanSpmbEnum::BAYAR_FORMULIR, 'label' => 'Bayar Formulir SPMB', 'deskripsi' => 'Transfer biaya formulir dan upload bukti pembayaran untuk membuka formulir lengkap', 'icon' => 'credit-card', 'route' => 'peserta.pembayaran.formulir', 'route_selesai' => 'peserta.pembayaran.status-formulir', 'aksi' => 'Bayar Formulir'],
            3 => ['internal' => 2, 'enum' => TahapanSpmbEnum::ISI_FORMULIR, 'label' => 'Isi Formulir SPMB', 'deskripsi' => 'Lengkapi dan kirim formulir SPMB setelah pembayaran formulir terverifikasi', 'icon' => 'file-earmark-text', 'route' => 'peserta.formulir.isi', 'route_selesai' => 'peserta.formulir.review', 'aksi' => 'Isi Formulir'],
            4 => ['internal' => 4, 'enum' => TahapanSpmbEnum::TES_ONLINE, 'icon' => 'laptop', 'route' => 'ujian.index', 'route_selesai' => 'ujian.index', 'aksi' => 'Mulai Tes'],
            5 => ['internal' => 5, 'enum' => TahapanSpmbEnum::WAWANCARA, 'icon' => 'people', 'route' => 'peserta.wawancara.info', 'route_selesai' => 'peserta.wawancara.info', 'aksi' => 'Lihat Info'],
            6 => ['internal' => 6, 'enum' => TahapanSpmbEnum::BAYAR_PERTAMA, 'icon' => 'wallet2', 'route' => 'peserta.pembayaran.pelunasan', 'route_selesai' => 'peserta.pembayaran.status-pelunasan', 'aksi' => 'Upload Bukti'],
            7 => ['internal' => 7, 'enum' => TahapanSpmbEnum::RESMI_DITERIMA, 'icon' => 'mortarboard', 'route' => 'peserta.konfirmasi-diterima', 'route_selesai' => 'peserta.konfirmasi-diterima', 'aksi' => 'Lihat Info'],
        ];
        
        $result = [];
        foreach ($tahapConfig as $num => $config) {
            $internal = $config['internal'];
            $kolomSelesai = "tahap_{$internal}_selesai";
            $statusInfo = $this->cekTahapanDibukaDetail($pengaturanTahapan, $internal, $tahapan);
            if ($num === 2) {
                $statusInfo = ['dibuka' => (bool) ($tahapan?->tahap_1_selesai ?? false), 'alasan' => null, 'tanggal_buka' => null, 'jadwal_label' => null, 'metode_pelaksanaan' => null, 'panduan_online' => null, 'keterangan' => null];
            } elseif ($num === 3) {
                $statusInfo['dibuka'] = (bool) ($tahapan?->tahap_3_selesai ?? false);
                if (! $statusInfo['dibuka']) {
                    $statusInfo['alasan'] = 'Verifikasi pembayaran formulir terlebih dahulu';
                }
            }

            $selesai = $internal === 1 ? ($tahapan?->$kolomSelesai ?? true) : ($tahapan?->$kolomSelesai ?? false);

            $route = $selesai ? ($config['route_selesai'] ?? $config['route']) : $config['route'];
            $aksi = $config['aksi'];
            if ($num === 2 && ! $selesai) {
                $pembayaranFormulir = $peserta->pembayaran->firstWhere('jenis', 'formulir');
                $buktiTerkirim = $pembayaranFormulir
                    && filled($pembayaranFormulir->bukti_file)
                    && $pembayaranFormulir->status !== 'ditolak';

                if ($buktiTerkirim) {
                    $route = $config['route_selesai'];
                    $aksi = $pembayaranFormulir->status === 'menunggu'
                        ? 'Menunggu Verifikasi'
                        : 'Lihat Status Pembayaran';
                }
                if ($pembayaranFormulir?->status === 'terverifikasi') {
                    $route = $config['route_selesai'];
                    $aksi = 'Lihat Status Pembayaran';
                }
            }
            
            $result[$num] = [
                'selesai' => $selesai,
                'label' => $config['label'] ?? $config['enum']->label(),
                'deskripsi' => $config['deskripsi'] ?? $config['enum']->deskripsi(),
                'icon' => $config['icon'],
                'route' => $route,
                'aksi' => $aksi,
                'dibuka' => $statusInfo['dibuka'],
                'alasan' => $statusInfo['alasan'],
                'tanggal_buka' => $statusInfo['tanggal_buka'],
                'jadwal_label' => $statusInfo['jadwal_label'] ?? null,
                'metode_pelaksanaan' => $statusInfo['metode_pelaksanaan'] ?? null,
                'panduan_online' => $statusInfo['panduan_online'] ?? null,
                'keterangan' => $statusInfo['keterangan'] ?? null,
            ];
        }
        
        return $result;
    }

    private function nomorTahapTampilan(Peserta $peserta): int
    {
        $tahapan = $peserta->tahapanSpmb;
        if (! $tahapan || ! $tahapan->tahap_1_selesai) {
            return 1;
        }
        if (($peserta->pembayaran->firstWhere('jenis', 'formulir')?->status ?? null) !== 'terverifikasi') {
            return 2;
        }
        if (! $tahapan->tahap_2_selesai) {
            return 3;
        }
        return match ((int) $tahapan->tahap_saat_ini) {
            1 => 1,
            2, 3 => 3,
            default => (int) $tahapan->tahap_saat_ini,
        };
    }

    /**
     * Cek apakah tahapan dibuka berdasarkan pengaturan waktu dengan detail alasan
     */
    private function cekTahapanDibukaDetail(array $pengaturan, int $tahap, $tahapanPeserta): array
    {
        $result = ['dibuka' => true, 'alasan' => null, 'tanggal_buka' => null, 'jadwal_label' => null, 'metode_pelaksanaan' => null, 'keterangan' => null];
        
        // Tahap 1 selalu dibuka
        if ($tahap === 1) {
            return $result;
        }

        // Tahap sebelumnya harus selesai. Pembayaran formulir adalah bagian
        // dari Tahap 2, tetapi tetap disimpan pada flag internal tahap 3.
        $tahapSebelumnya = $tahap - 1;
        $kolomSebelumnya = "tahap_{$tahapSebelumnya}_selesai";
        if (!($tahapanPeserta?->$kolomSebelumnya ?? false)) {
            $result['dibuka'] = false;
            $result['alasan'] = 'Selesaikan tahap sebelumnya terlebih dahulu';
            return $result;
        }

        // Jadwal PER GELOMBANG: pakai tahun ajaran + gelombang peserta ybs.
        $peserta = $tahapanPeserta?->peserta;
        $tahunAjaranId = $peserta?->tahun_ajaran_id;
        $gelombangId = $peserta?->gelombang_pendaftaran_id;

        if ($tahunAjaranId) {
            return app(\App\Services\JadwalAlurService::class)
                ->statusTahap((int) $tahunAjaranId, $gelombangId ? (int) $gelombangId : null, $tahap);
        }

        // Fallback lama (tanpa tahun ajaran): pengaturan global.
        $key = "tahap_{$tahap}";
        return app(\App\Services\PengaturanService::class)->statusAksesTahap(
            $tahap,
            $pengaturan[$key] ?? []
        );
    }

    /**
     * Hitung berkas yang belum diunggah
     */
    private function hitungBerkasBelumLengkap($formulir): array
    {
        if (!$formulir) {
            return ['count' => 0, 'fields' => []];
        }

        $berkasFields = [
            'file_kk' => 'Kartu Keluarga (KK)',
            'file_akta' => 'Akta Lahir',
            'file_ijazah' => 'Ijazah SMP',
            'file_bpjs' => 'Kartu BPJS',
            'file_ktp_ibu' => 'KTP Ibu',
            'file_ktp_ayah' => 'KTP Ayah',
        ];

        $belumLengkap = [];
        foreach ($berkasFields as $field => $label) {
            if (empty($formulir->$field)) {
                $belumLengkap[] = $label;
            }
        }

        return [
            'count' => count($belumLengkap),
            'fields' => $belumLengkap,
        ];
    }

    private function buildKelengkapanPascakelulusan(Peserta $peserta): array
    {
        if (!$this->sudahLulusFinal($peserta)) {
            return ['aktif' => false, 'items' => [], 'total' => 0];
        }

        $items = [];
        $formulir = $peserta->formulirSpmb;
        $berkas = $this->hitungBerkasBelumLengkap($formulir);
        $fieldWajib = $formulir ? $this->hitungFieldFormulirBelumLengkap($formulir) : ['Formulir SPMB'];

        if (!$formulir || !empty($fieldWajib) || $berkas['count'] > 0) {
            $detail = [];
            if (!$formulir) {
                $detail[] = 'Formulir belum pernah diisi.';
            } elseif (!empty($fieldWajib)) {
                $detail[] = 'Data wajib belum lengkap: ' . implode(', ', $fieldWajib) . '.';
            }
            if ($berkas['count'] > 0) {
                $detail[] = 'Berkas belum diunggah: ' . implode(', ', $berkas['fields']) . '.';
            }

            $items[] = [
                'icon' => 'file-earmark-text',
                'judul' => 'Formulir dan berkas belum lengkap',
                'detail' => implode(' ', $detail),
                'route' => route('peserta.formulir.review'),
                'aksi' => 'Perbaiki Formulir',
                'level' => 'warning',
            ];
        }

        if (!$this->adaPembayaran($peserta, 'formulir')) {
            $items[] = [
                'icon' => 'credit-card',
                'judul' => 'Bukti pembayaran formulir belum ada',
                'detail' => 'Silakan upload bukti pembayaran formulir agar data keuangan peserta lengkap.',
                'route' => route('peserta.pembayaran.formulir'),
                'aksi' => 'Upload Bukti Formulir',
                'level' => 'warning',
            ];
        }

        foreach ($this->ambilTesBelumLengkap($peserta) as $tesBelumLengkap) {
            if (in_array($tesBelumLengkap['status'] ?? null, ['selesai', 'lulus', 'diloloskan'], true)) {
                continue;
            }

            $items[] = $tesBelumLengkap;
        }

        $wawancara = $this->hitungKelengkapanWawancara($peserta->wawancara);
        if ($wawancara['count'] > 0) {
            $items[] = [
                'icon' => 'people',
                'judul' => 'Data wawancara belum lengkap',
                'detail' => 'Bagian belum lengkap: ' . implode(', ', $wawancara['fields']) . '.',
                'route' => route('peserta.wawancara.info'),
                'aksi' => 'Lengkapi Wawancara',
                'level' => 'warning',
            ];
        }

        if (!$this->adaPembayaran($peserta, 'pertama')) {
            $items[] = [
                'icon' => 'wallet2',
                'judul' => 'Bukti pembayaran tahap pertama belum ada',
                'detail' => 'Silakan upload bukti pembayaran tahap pertama atau pelunasan awal.',
                'route' => route('peserta.pembayaran.pelunasan'),
                'aksi' => 'Upload Bukti Bayar',
                'level' => 'warning',
            ];
        }

        return [
            'aktif' => !empty($items),
            'items' => $items,
            'total' => count($items),
        ];
    }

    private function hitungFieldFormulirBelumLengkap($formulir): array
    {
        $fields = [
            'nama_lengkap' => 'Nama lengkap',
            'tanggal_lahir' => 'Tanggal lahir',
            'jenis_kelamin' => 'Jenis kelamin',
            'asal_sekolah' => 'Asal sekolah SMP',
            'nama_ayah' => 'Nama ayah',
            'nama_ibu' => 'Nama ibu',
        ];

        $kosong = [];
        foreach ($fields as $field => $label) {
            if (empty($formulir->$field)) {
                $kosong[] = $label;
            }
        }

        return $kosong;
    }

    private function adaPembayaran(Peserta $peserta, string $jenis): bool
    {
        return Pembayaran::where('peserta_id', $peserta->id)
            ->where('jenis', $jenis)
            ->exists();
    }

    private function ambilTesBelumLengkap(Peserta $peserta): array
    {
        $tesService = app(\App\Services\TesService::class);
        $daftarTes = $tesService->ambilTesTersediaUntukPeserta($peserta);
        $items = [];

        foreach ($daftarTes as $tes) {
            $isPsikotes = \App\Models\PsikotesKepribadianConfig::where('tes_id', $tes->id)->exists();
            $gayaBelajarConfig = \App\Models\GayaBelajarConfig::where('tes_id', $tes->id)->first();
            $isGayaBelajar = $gayaBelajarConfig && $gayaBelajarConfig->aktif;
            $isMbti = \App\Models\MbtiConfig::where('tes_id', $tes->id)->exists();
            $profilingConfig = \App\Models\ProfilingConfig::where('tes_id', $tes->id)->first();
            $isProfiling = $profilingConfig && $profilingConfig->aktif;

            $sesiAktif = SesiTes::where('peserta_id', $peserta->id)
                ->where('tes_id', $tes->id)
                ->where('status', 'berlangsung')
                ->latest()
                ->first();

            $sesiSelesai = SesiTes::where('peserta_id', $peserta->id)
                ->where('tes_id', $tes->id)
                ->whereIn('status', ['selesai', 'timeout'])
                ->latest()
                ->first();

            if ($sesiSelesai?->status === 'timeout') {
                $items[] = [
                    'icon' => 'hourglass-bottom',
                    'judul' => $tes->nama,
                    'detail' => 'Tes berakhir karena waktu habis. Anda dapat langsung mengerjakan ulang.',
                    'route' => route('ujian.konfirmasi', $tes),
                    'aksi' => 'Kerjakan Ulang',
                    'level' => 'warning',
                ];
                continue;
            }

            if ($sesiSelesai) {
                if ($isMbti || $isProfiling || $isGayaBelajar || $isPsikotes) {
                    $items[] = [
                        'icon' => 'check-circle',
                        'judul' => $tes->nama,
                        'detail' => 'Tes selesai dan hasil sudah tersimpan.',
                        'route' => route('ujian.hasil', $sesiSelesai),
                        'aksi' => 'Selesai',
                        'status' => 'selesai',
                        'level' => 'success',
                    ];
                    continue;
                }

                $lulus = $sesiSelesai->nilai !== null && $sesiSelesai->nilai >= $tes->nilai_lulus;
                $diloloskan = $sesiSelesai->status_verifikasi_tes === 'diloloskan';

                if ($diloloskan) {
                    $items[] = [
                        'icon' => 'shield-check',
                        'judul' => $tes->nama,
                        'detail' => 'Nilai di bawah ambang, tetapi telah diloloskan secara manual oleh admin.',
                        'route' => route('ujian.hasil', $sesiSelesai),
                        'aksi' => 'Diloloskan Admin',
                        'status' => 'diloloskan',
                        'level' => 'success',
                    ];
                    continue;
                }

                if ($lulus) {
                    $items[] = [
                        'icon' => 'check-circle',
                        'judul' => $tes->nama,
                        'detail' => 'Nilai '.number_format((float) $sesiSelesai->nilai, 1).' memenuhi nilai lulus '.$tes->nilai_lulus.'.',
                        'route' => route('ujian.hasil', $sesiSelesai),
                        'aksi' => 'Lulus',
                        'status' => 'lulus',
                        'level' => 'success',
                    ];
                    continue;
                }

                $items[] = [
                    'icon' => 'arrow-repeat',
                    'judul' => $tes->nama,
                    'detail' => 'Nilai ujian akhir belum mencukupi ('.number_format((float) $sesiSelesai->nilai, 1).' dari nilai lulus '.$tes->nilai_lulus.'). Silakan kerjakan ulang.',
                    'route' => route('ujian.konfirmasi', $tes),
                    'aksi' => 'Kerjakan Ulang',
                    'status' => 'kerjakan_ulang',
                    'level' => 'danger',
                ];
                continue;
            }

            $items[] = [
                'icon' => 'laptop',
                'judul' => $tes->nama,
                'detail' => $sesiAktif ? 'Tes sedang berjalan dan belum diselesaikan.' : 'Tes belum pernah dikerjakan.',
                'route' => $sesiAktif ? route('ujian.kerjakan', $sesiAktif) : route('ujian.konfirmasi', $tes),
                'aksi' => $sesiAktif ? 'Lanjutkan Tes' : 'Mulai Tes',
                'status' => $sesiAktif ? 'berlangsung' : 'belum_mulai',
                'level' => 'danger',
            ];
        }

        return $items;
    }

    private function hitungKelengkapanWawancara($wawancara): array
    {
        $fields = [
            'jawaban_ortu' => 'Form pertanyaan orang tua',
            'jawaban_siswa' => 'Form pertanyaan siswa',
            'surat_pernyataan_siswa' => 'Surat pernyataan siswa',
            'surat_pernyataan_ortu' => 'Surat pernyataan orang tua',
            'file_tes_pegon' => 'Tes pegon',
            'file_voice_quran' => 'Rekaman bacaan Quran',
        ];

        if (!$wawancara) {
            return ['count' => count($fields), 'fields' => array_values($fields)];
        }

        $kosong = [];
        foreach ($fields as $field => $label) {
            if (empty($wawancara->$field)) {
                $kosong[] = $label;
            }
        }

        return ['count' => count($kosong), 'fields' => $kosong];
    }

    private function wawancaraLengkap($wawancara): bool
    {
        return $this->hitungKelengkapanWawancara($wawancara)['count'] === 0;
    }

    private function sudahLulusFinal(Peserta $peserta): bool
    {
        return ($peserta->tahapanSpmb?->status_kelulusan === 'lulus')
            && (bool) ($peserta->tahapanSpmb?->tahap_7_selesai ?? false);
    }

    private function alurBayarDulu(Peserta $peserta): bool
    {
        $formulir = $peserta->formulirSpmb;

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
}

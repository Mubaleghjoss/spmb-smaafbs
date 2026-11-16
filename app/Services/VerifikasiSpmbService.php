<?php

namespace App\Services;

use App\Models\FormulirSpmb;
use App\Models\Pembayaran;
use App\Models\Pengguna;
use App\Models\Peserta;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class VerifikasiSpmbService
{
    public function __construct(
        private SpmbService $spmbService,
        private PembayaranService $pembayaranService,
        private FormulirSpmbService $formulirService
    ) {}

    /**
     * Ambil daftar peserta untuk verifikasi dengan filter
     */
    public function ambilDaftarVerifikasi(array $filter, int $perHalaman = 15): LengthAwarePaginator
    {
        $query = Peserta::with(['tahapanSpmb', 'formulirSpmb', 'pembayaran'])
            ->whereHas('tahapanSpmb');

        if (! empty($filter['tahap'])) {
            $query->whereHas('tahapanSpmb', function ($q) use ($filter) {
                $q->where('tahap_saat_ini', $filter['tahap']);
            });
        }

        if (! empty($filter['status'])) {
            // Filter berdasarkan status verifikasi
            if ($filter['status'] === 'menunggu') {
                // Formulir lengkap otomatis membuka Tahap 3; antrean kerja
                // panitia hanya pembayaran dan verifikasi tahapan berikutnya.
                $query->whereHas('pembayaran', fn ($p) => $p->where('status', 'menunggu'));
            }
        }

        if (! empty($filter['cari'])) {
            $query->where(function ($q) use ($filter) {
                $q->where('nama', 'like', "%{$filter['cari']}%")
                    ->orWhere('nomor_pendaftaran', 'like', "%{$filter['cari']}%");
            });
        }

        return $query->latest()->paginate($perHalaman);
    }

    /**
     * Verifikasi pembayaran formulir
     */
    public function verifikasiPembayaranFormulir(Pembayaran $pembayaran, Pengguna $admin): void
    {
        $this->pembayaranService->verifikasi($pembayaran, $admin);
    }

    /**
     * Tolak pembayaran formulir
     */
    public function tolakPembayaranFormulir(Pembayaran $pembayaran, string $alasan, Pengguna $admin): void
    {
        $this->pembayaranService->tolak($pembayaran, $alasan, $admin);
        $this->kirimNotifikasiPenolakan($pembayaran->peserta, 'pembayaran_formulir', $alasan);
    }

    /**
     * Verifikasi formulir SPMB
     */
    public function verifikasiFormulir(FormulirSpmb $formulir, Pengguna $admin): void
    {
        $this->formulirService->verifikasi($formulir, $admin);
    }

    /**
     * Tolak formulir SPMB
     */
    public function tolakFormulir(FormulirSpmb $formulir, string $alasan, Pengguna $admin): void
    {
        $this->formulirService->tolak($formulir, $alasan, $admin);
        $this->kirimNotifikasiPenolakan($formulir->peserta, 'formulir', $alasan);
    }

    /**
     * Verifikasi wawancara
     */
    public function verifikasiWawancara(Peserta $peserta, array $data, Pengguna $admin): void
    {
        DB::transaction(function () use ($peserta, $data, $admin) {
            // Simpan hasil wawancara jika ada model khusus
            // Untuk saat ini, langsung update tahapan
            if ($data['lulus'] ?? false) {
                $this->spmbService->selesaikanTahapan($peserta, 5, $admin->id);
            }
        });
    }

    /**
     * Verifikasi berkas
     */
    public function verifikasiBerkas(Peserta $peserta, array $dokumen, Pengguna $admin): void
    {
        DB::transaction(function () use ($dokumen) {
            // Simpan checklist dokumen
            // Untuk saat ini, langsung update tahapan jika semua dokumen lengkap
            $semuaLengkap = collect($dokumen)->every(fn ($v) => $v === true || $v === '1');

            if ($semuaLengkap) {
                // Berkas adalah bagian dari tahap 5 (wawancara)
                // Jadi tidak perlu update tahapan terpisah
            }
        });
    }

    /**
     * Verifikasi pelunasan
     */
    public function verifikasiPelunasan(Pembayaran $pembayaran, Pengguna $admin): void
    {
        DB::transaction(function () use ($pembayaran, $admin) {
            $this->pembayaranService->verifikasi($pembayaran, $admin);
        });
    }

    /**
     * Tolak pelunasan
     */
    public function tolakPelunasan(Pembayaran $pembayaran, string $alasan, Pengguna $admin): void
    {
        $this->pembayaranService->tolak($pembayaran, $alasan, $admin);
        $this->kirimNotifikasiPenolakan($pembayaran->peserta, 'pelunasan', $alasan);
    }

    /**
     * Kirim notifikasi penolakan ke peserta
     */
    public function kirimNotifikasiPenolakan(Peserta $peserta, string $jenis, string $alasan): void
    {
        // Implementasi notifikasi (email/SMS/in-app)
        // Untuk saat ini, log saja
        \Log::info("Notifikasi penolakan {$jenis} untuk peserta {$peserta->nomor_pendaftaran}: {$alasan}");

        // TODO: Implementasi email notification
        // if ($peserta->email) {
        //     Mail::to($peserta->email)->send(new PenolakanNotification($peserta, $jenis, $alasan));
        // }
    }

    /**
     * Ambil statistik verifikasi
     */
    public function ambilStatistik(): array
    {
        $pembayaranMenunggu = Pembayaran::where('status', 'menunggu')
            ->where('jenis', 'formulir')
            ->whereNotNull('bukti_file')
            ->whereRaw("TRIM(bukti_file) <> ''")
            ->whereHas('peserta')
            ->count();
        $pelunasanMenunggu = Pembayaran::where('status', 'menunggu')
            ->where('jenis', 'pertama')
            ->whereNotNull('bukti_file')
            ->whereRaw("TRIM(bukti_file) <> ''")
            ->whereHas('peserta')
            ->count();
        $formulirMenunggu = FormulirSpmb::where('status_verifikasi', 'menunggu')
            ->whereHas('peserta')
            ->count();
        $hasilTesMenunggu = \App\Models\SesiTes::whereIn('status', ['selesai', 'timeout'])
            ->whereHas('peserta')
            ->where(function ($status) {
                $status->where('status_verifikasi_tes', 'menunggu')
                    ->orWhereNull('status_verifikasi_tes');
            })
            ->whereHas('tes', function ($q) {
                $q->whereColumn('sesi_tes.nilai', '<', 'tes.nilai_lulus');
            })
            ->count();
        $wawancaraMenunggu = Peserta::whereHas('tahapanSpmb', function ($q) {
            $q->where('tahap_4_selesai', true)
                ->where('tahap_5_selesai', false);
        })->whereHas('wawancara', function ($q) {
            $q->lengkapUntukReview()
                ->whereNotNull('diisi_peserta_pada')
                ->where('hasil_wawancara', 'menunggu');
        })->count();
        $kelulusanMenunggu = Peserta::whereHas('tahapanSpmb', function ($q) {
            $q->where('tahap_saat_ini', 7)
                ->where(function ($status) {
                    $status->whereNull('status_kelulusan')
                        ->orWhere('status_kelulusan', 'menunggu');
                });
        })->count();
        // Badge menu menghitung peserta unik dari query antrean yang sama
        // dengan tabel, agar satu peserta dengan beberapa pekerjaan admin
        // tidak terhitung lebih dari sekali.
        $totalAntreanMenunggu = $this->queryAntreanMenunggu()->count();

        return [
            'pembayaran_menunggu' => $pembayaranMenunggu,
            'pelunasan_menunggu' => $pelunasanMenunggu,
            'formulir_menunggu' => $formulirMenunggu,
            'hasil_tes_menunggu' => $hasilTesMenunggu,
            'wawancara_menunggu' => $wawancaraMenunggu,
            'kelulusan_menunggu' => $kelulusanMenunggu,
            'total_antrean_menunggu' => $totalAntreanMenunggu,
            'total_peserta' => Peserta::count(),
            'peserta_per_tahap' => $this->hitungPesertaPerTahap(),
        ];
    }

    /**
     * Hitung peserta per tahap
     */
    private function hitungPesertaPerTahap(): array
    {
        $hasil = [];
        for ($i = 1; $i <= 7; $i++) {
            // Lewat relasi peserta agar ikut ter-scope periode aktif (PeriodeScope).
            $hasil[$i] = Peserta::whereHas('tahapanSpmb', fn ($q) => $q->where('tahap_saat_ini', $i))->count();
        }

        return $hasil;
    }

    /**
     * Ambil daftar peserta yang benar-benar membutuhkan tindakan verifikasi admin.
     */
    public function ambilDaftarAntreanMenunggu(int $perHalaman = 15, ?string $cari = null): LengthAwarePaginator
    {
        $query = $this->queryAntreanMenunggu()
            ->with(['tahapanSpmb', 'formulirSpmb', 'pembayaran', 'sesiTes.tes', 'wawancara']);

        if ($cari !== null && trim($cari) !== '') {
            $query->where(function ($q) use ($cari) {
                $q->where('nama', 'like', "%{$cari}%")
                    ->orWhere('nomor_pendaftaran', 'like', "%{$cari}%");
            });
        }

        return $query->latest()->paginate($perHalaman);
    }

    /**
     * Query sumber tunggal untuk badge dan daftar antrean verifikasi.
     */
    private function queryAntreanMenunggu(): Builder
    {
        return Peserta::query()
            ->where(function ($q) {
                $q->whereHas('pembayaran', function ($pembayaran) {
                    $pembayaran
                        ->whereIn('jenis', ['formulir', 'pertama'])
                        ->where('status', 'menunggu')
                        ->whereNotNull('bukti_file')
                        ->whereRaw("TRIM(bukti_file) <> ''");
                })->orWhere(function ($wawancara) {
                    $wawancara
                        ->whereHas('tahapanSpmb', function ($tahap) {
                            $tahap->where('tahap_4_selesai', true)
                                ->where('tahap_5_selesai', false);
                        })
                        ->whereHas('wawancara', function ($q) {
                            $q->lengkapUntukReview()
                                ->whereNotNull('diisi_peserta_pada')
                                ->where('hasil_wawancara', 'menunggu');
                        });
                })->orWhereHas('sesiTes', function ($sesi) {
                    $sesi->whereIn('status', ['selesai', 'timeout'])
                        ->where(function ($status) {
                            $status->where('status_verifikasi_tes', 'menunggu')
                                ->orWhereNull('status_verifikasi_tes');
                        })
                        ->whereHas('tes', function ($tes) {
                            $tes->whereColumn('sesi_tes.nilai', '<', 'tes.nilai_lulus');
                        });
                })->orWhereHas('tahapanSpmb', function ($tahap) {
                    $tahap->where('tahap_saat_ini', 7)
                        ->where(function ($status) {
                            $status->whereNull('status_kelulusan')
                                ->orWhere('status_kelulusan', 'menunggu');
                        });
                });
            });
    }

    /**
     * Ambil pembayaran yang menunggu verifikasi
     */
    public function ambilPembayaranMenunggu(string $jenis, int $perHalaman = 15): LengthAwarePaginator
    {
        return Pembayaran::with('peserta')
            ->where('jenis', $jenis)
            ->where('status', 'menunggu')
            ->whereNotNull('bukti_file')
            ->whereRaw("TRIM(bukti_file) <> ''")
            ->whereHas('peserta') // Hanya ambil yang punya peserta
            ->latest()
            ->paginate($perHalaman);
    }

    /**
     * Ambil formulir yang menunggu verifikasi
     */
    public function ambilFormulirMenunggu(int $perHalaman = 15): LengthAwarePaginator
    {
        return FormulirSpmb::with('peserta')
            ->where('status_verifikasi', 'menunggu')
            ->latest()
            ->paginate($perHalaman);
    }
}

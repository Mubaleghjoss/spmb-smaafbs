<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GelombangPendaftaran;
use App\Services\JadwalAlurService;
use App\Services\PeriodeContextService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Satu halaman terpusat: ALUR & JADWAL SPMB per tahap (1..7), per PERIODE (tahun ajaran)
 * dan per GELOMBANG. Sumber tunggal — sinkron ke halaman publik /jadwal, timeline
 * frontend, dan status tahap di dashboard peserta.
 */
class AlurJadwalController extends Controller
{
    private const SESSION_GELOMBANG_KEY = 'admin_alur_jadwal_gelombang_id';

    public function __construct(
        private JadwalAlurService $jadwalAlur,
        private PeriodeContextService $periode,
    ) {}

    public function index(Request $request): View
    {
        // Keep the year explicit in the URL when a wave is selected. Relying only
        // on the admin session can show/save a different year's schedule when the
        // same ?gelombang=<id> link is opened in another session.
        $requestedTahunAjaranId = $request->integer('tahun_ajaran') ?: null;
        $tahunAjaranId = $requestedTahunAjaranId ?? $this->periode->tahunAjaranId();
        if ($tahunAjaranId === null) {
            $tahunAjaranId = optional($this->periode->pilihanTahunAjaran()->firstWhere('default', true))->id
                ?? optional($this->periode->pilihanTahunAjaran()->first())->id;
        }

        $tahunAjaran = $this->periode->pilihanTahunAjaran()->firstWhere('id', $tahunAjaranId);

        // Daftar gelombang pada tahun ini
        $daftarGelombang = $tahunAjaranId
            ? $this->jadwalAlur->gelombangTahun((int) $tahunAjaranId)
            : collect();

        // Gelombang terpilih: dari query, else gelombang publik terpilih, else pertama.
        $gelombangId = $request->integer('gelombang') ?: null;
        if ($gelombangId && ! $daftarGelombang->firstWhere('id', $gelombangId)) {
            $gelombangId = null; // id tidak valid utk tahun ini
        }
        if (! $gelombangId && $daftarGelombang->isNotEmpty()) {
            $gelombangId = optional($this->jadwalAlur->gelombangPublikTerpilih((int) $tahunAjaranId))->id
                ?? $daftarGelombang->first()->id;
        }

        if ($gelombangId) {
            session([self::SESSION_GELOMBANG_KEY => (int) $gelombangId]);
        } else {
            session()->forget(self::SESSION_GELOMBANG_KEY);
        }

        $gelombang = $gelombangId ? $daftarGelombang->firstWhere('id', $gelombangId) : null;

        $jadwal = $tahunAjaranId
            ? $this->jadwalAlur->jadwalGelombang((int) $tahunAjaranId, $gelombangId)
            : [];

        return view('admin.pengaturan.alur-jadwal', [
            'tahunAjaranId' => $tahunAjaranId,
            'tahunAjaran' => $tahunAjaran,
            'daftarTahun' => $this->periode->pilihanTahunAjaran(),
            'daftarGelombang' => $daftarGelombang,
            'gelombangId' => $gelombangId,
            'gelombang' => $gelombang,
            'jadwal' => $jadwal,
            'periodeSemua' => $this->periode->semuaPeriode(),
        ]);
    }

    public function simpan(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'tahun_ajaran_id' => 'required|integer|exists:tahun_ajaran,id',
            'gelombang_pendaftaran_id' => [
                'nullable',
                'integer',
                Rule::exists('gelombang_pendaftaran', 'id')
                    ->where('tahun_ajaran_id', $request->input('tahun_ajaran_id')),
            ],
            'tahap' => 'required|array',
            'tahap.*.dibuka' => 'nullable',
            'tahap.*.tanggal_buka' => 'nullable|date',
            'tahap.*.waktu_mulai' => 'nullable',
            'tahap.*.tanggal_tutup' => 'nullable|date',
            'tahap.*.waktu_selesai' => 'nullable',
            'tahap.*.lokasi' => 'nullable|string|max:255',
            'tahap.*.metode_pelaksanaan' => 'nullable|in:online,offline',
            'tahap.*.panduan_online' => 'nullable|string|max:2000',
            'tahap.*.keterangan' => 'nullable|string|max:2000',
        ]);

        $gelombangId = $validated['gelombang_pendaftaran_id'] ?? null;

        $this->jadwalAlur->simpanJadwalGelombang(
            (int) $validated['tahun_ajaran_id'],
            $gelombangId ? (int) $gelombangId : null,
            $validated['tahap']
        );

        $namaGel = $gelombangId
            ? optional(GelombangPendaftaran::find($gelombangId))->nama
            : 'semua gelombang (tingkat tahun)';

        return redirect()
            ->route('admin.alur-jadwal.index', [
                'tahun_ajaran' => $validated['tahun_ajaran_id'],
                'gelombang' => $gelombangId,
            ])
            ->with('success', "Jadwal & alur untuk {$namaGel} berhasil disimpan.");
    }
}

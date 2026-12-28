<?php

namespace App\Http\Middleware;

use App\Models\Peserta;
use App\Services\JadwalAlurService;
use App\Services\PengaturanService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PastikanTahapSpmbDibuka
{
    public function __construct(
        private PengaturanService $pengaturanService,
        private JadwalAlurService $jadwalAlurService,
    ) {}

    public function handle(Request $request, Closure $next, string $tahap): Response
    {
        $nomorTahap = (int) $tahap;
        $peserta = Peserta::with('tahapanSpmb')->find(session('peserta_id'));

        if (!$peserta) {
            return redirect()->route('peserta.login')
                ->with('error', 'Sesi peserta tidak ditemukan. Silakan login kembali.');
        }

        $status = $peserta->tahun_ajaran_id
            ? $this->jadwalAlurService->statusTahap(
                (int) $peserta->tahun_ajaran_id,
                $peserta->gelombang_pendaftaran_id ? (int) $peserta->gelombang_pendaftaran_id : null,
                $nomorTahap,
            )
            : $this->pengaturanService->statusAksesTahap($nomorTahap);
        // Tahap 7 adalah pengumuman terjadwal: status lulus/tidak lulus tidak
        // boleh membuka hasil sebelum jadwal publikasi dibuka.
        if ($nomorTahap !== 7) {
            $kolomSelesai = "tahap_{$nomorTahap}_selesai";
            if ($peserta->tahapanSpmb?->$kolomSelesai) {
                return $next($request);
            }
        }

        if (!($status['dibuka'] ?? true)) {
            return redirect()->route('peserta.dashboard')
                ->with('error', $status['alasan'] ?? 'Tahap ini belum dibuka oleh admin.');
        }

        return $next($request);
    }
}

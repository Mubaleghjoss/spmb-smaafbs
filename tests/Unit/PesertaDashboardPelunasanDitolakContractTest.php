<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class PesertaDashboardPelunasanDitolakContractTest extends TestCase
{
    public function test_dashboard_menampilkan_keterangan_dan_upload_ulang_saat_pelunasan_ditolak(): void
    {
        $view = file_get_contents(dirname(__DIR__, 2) . '/resources/views/peserta/dashboard.blade.php');

        self::assertStringContainsString("\$pembayaranPelunasan = \$peserta->pembayaran->firstWhere('jenis', 'pertama');", $view);
        self::assertStringContainsString("\$pembayaranPelunasan?->status === 'ditolak'", $view);
        self::assertStringContainsString('Bukti pembayaran pelunasan ditolak', $view);
        self::assertStringContainsString('$pembayaranPelunasan->catatan', $view);
        self::assertStringContainsString('Upload Ulang Bukti', $view);
        self::assertStringContainsString("route('peserta.pembayaran.pelunasan')", $view);
    }
}
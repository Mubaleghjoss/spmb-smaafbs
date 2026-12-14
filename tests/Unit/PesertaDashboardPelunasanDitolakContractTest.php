<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class PesertaDashboardPelunasanDitolakContractTest extends TestCase
{
    public function test_dashboard_menampilkan_keterangan_dan_upload_ulang_saat_pelunasan_ditolak(): void
    {
        $controller = file_get_contents(dirname(__DIR__, 2) . '/app/Http/Controllers/Peserta/DashboardSpmbController.php');
        $view = file_get_contents(dirname(__DIR__, 2) . '/resources/views/peserta/dashboard.blade.php');

        self::assertStringContainsString("'pembayaran' => fn (\$query) => \$query->orderByDesc('id')", $controller);
        self::assertStringContainsString("\$pembayaranPelunasan = \$peserta->pembayaran->firstWhere('jenis', 'pertama');", $view);
        self::assertStringContainsString("\$pembayaranPelunasan?->status === 'ditolak'", $view);
        self::assertStringContainsString('Bukti pembayaran pelunasan ditolak', $view);
        self::assertStringContainsString('$pembayaranPelunasan->catatan', $view);
        self::assertStringContainsString('Upload Ulang Bukti', $view);
        self::assertStringContainsString("route('peserta.pembayaran.pelunasan')", $view);
    }

    public function test_status_pelunasan_menampilkan_bukti_yang_ditolak(): void
    {
        $view = file_get_contents(dirname(__DIR__, 2) . '/resources/views/peserta/pembayaran/status-pelunasan.blade.php');

        self::assertStringContainsString("Storage::url(\$pembayaran->bukti_file)", $view);
        self::assertStringContainsString('Bukti yang diupload', $view);
        self::assertStringContainsString("\$pembayaran->status === 'ditolak'", $view);
    }

    public function test_form_upload_menampilkan_bukti_lama_yang_ditolak(): void
    {
        $view = file_get_contents(dirname(__DIR__, 2) . '/resources/views/peserta/pembayaran/pelunasan.blade.php');

        self::assertStringContainsString("Storage::url(\$pembayaran->bukti_file)", $view);
        self::assertStringContainsString('Bukti yang ditolak sebelumnya', $view);
        self::assertStringContainsString("?->status === \\App\\Enums\\StatusPembayaran::DITOLAK->value", $view);
    }
}
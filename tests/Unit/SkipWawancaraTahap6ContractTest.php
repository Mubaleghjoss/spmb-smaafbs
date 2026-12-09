<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class SkipWawancaraTahap6ContractTest extends TestCase
{
    public function test_tes_online_membuka_wawancara_dan_isian_lengkap_membuka_tahap_6(): void
    {
        $ujian = file_get_contents(dirname(__DIR__, 2) . '/app/Services/UjianService.php');
        $controller = file_get_contents(dirname(__DIR__, 2) . '/app/Http/Controllers/Admin/VerifikasiSpmbController.php');
        $pesertaController = file_get_contents(dirname(__DIR__, 2) . '/app/Http/Controllers/Peserta/DashboardSpmbController.php');
        $view = file_get_contents(dirname(__DIR__, 2) . '/resources/views/peserta/wawancara-info.blade.php');

        self::assertStringContainsString('$spmbService->selesaikanTahapan($peserta, 4);', $ujian);
        self::assertStringNotContainsString('$spmbService->selesaikanTahapan($peserta, 5);', $ujian);
        self::assertStringContainsString('$spmbService->selesaikanTahapan($peserta, 4, $admin->id);', $controller);
        self::assertStringNotContainsString('$spmbService->selesaikanTahapan($peserta, 5, $admin->id);', $controller);
        self::assertStringContainsString('if ($this->wawancaraLengkap($wawancara))', $pesertaController);
        self::assertStringContainsString('$spmbService->selesaikanTahapan($peserta, 5);', $pesertaController);
        self::assertStringNotContainsString('$spmbService->selesaikanTahapan($peserta, 6);', $pesertaController);
        self::assertStringContainsString('Tahap 6 sudah terbuka untuk upload bukti pembayaran.', $pesertaController);
        self::assertStringContainsString("'file_voice_quran' => 'Rekaman bacaan Quran'", $pesertaController);
        self::assertStringContainsString('Tahap 6 terbuka untuk upload bukti pembayaran pertama.', $view);
        self::assertStringNotContainsString('Tahap 6 sudah terbuka otomatis.', $view);
        self::assertStringNotContainsString('tanpa verifikasi admin', $view);
        self::assertStringNotContainsString('setelah Tim SPMB menyatakan Anda lulus wawancara', $view);
    }
}
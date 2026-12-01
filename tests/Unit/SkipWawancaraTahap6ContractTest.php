<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class SkipWawancaraTahap6ContractTest extends TestCase
{
    public function test_peserta_lulus_tes_langsung_menyelesaikan_tahap_5(): void
    {
        $ujian = file_get_contents(dirname(__DIR__, 2) . '/app/Services/UjianService.php');
        $controller = file_get_contents(dirname(__DIR__, 2) . '/app/Http/Controllers/Admin/VerifikasiSpmbController.php');

        self::assertStringContainsString('$spmbService->selesaikanTahapan($peserta, 4);', $ujian);
        self::assertStringContainsString('$spmbService->selesaikanTahapan($peserta, 5);', $ujian);
        self::assertStringContainsString('$spmbService->selesaikanTahapan($peserta, 4, $admin->id);', $controller);
        self::assertStringContainsString('$spmbService->selesaikanTahapan($peserta, 5, $admin->id);', $controller);
    }

    public function test_migration_memindahkan_peserta_existing_tahap_5_ke_tahap_6(): void
    {
        $migration = file_get_contents(dirname(__DIR__, 2) . '/database/migrations/2026_11_16_030000_skip_wawancara_for_existing_stage5_participants.php');

        self::assertStringContainsString("->where('tahap_saat_ini', 5)", $migration);
        self::assertStringContainsString("'tahap_5_selesai' => true", $migration);
        self::assertStringContainsString("'tahap_saat_ini' => 6", $migration);
    }
}
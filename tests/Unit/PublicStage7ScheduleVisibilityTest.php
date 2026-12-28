<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class PublicStage7ScheduleVisibilityTest extends TestCase
{
    public function test_public_status_requires_stage_7_schedule_before_showing_graduation_result(): void
    {
        $controller = file_get_contents(__DIR__ . '/../../app/Http/Controllers/PublicController.php');

        self::assertStringContainsString('use App\\Services\\JadwalAlurService;', $controller);
        self::assertStringContainsString('private JadwalAlurService $jadwalAlurService', $controller);
        self::assertStringContainsString('$tahap7Dibuka && $tahap7Selesai && $statusKelulusan === \'lulus\'', $controller);
        self::assertStringContainsString('$tahap7Dibuka && $statusKelulusan === \'tidak_lulus\'', $controller);
        self::assertStringContainsString('$statusLabel = \'MENUNGGU PENGUMUMAN\';', $controller);
        self::assertStringContainsString('private function tahap7Dibuka(Peserta $peserta): bool', $controller);
        self::assertStringContainsString('if (!$this->tahap7Dibuka($peserta)', $controller);
    }
}

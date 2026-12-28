<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ParticipantDashboardStage7AndCompletenessTest extends TestCase
{
    public function test_stage_7_dashboard_uses_schedule_and_completeness_hides_finished_tests(): void
    {
        $controller = file_get_contents(__DIR__ . '/../../app/Http/Controllers/Peserta/DashboardSpmbController.php');
        $view = file_get_contents(__DIR__ . '/../../resources/views/peserta/dashboard.blade.php');

        self::assertStringContainsString('->statusTahap((int) $tahunAjaranId, $gelombangId ? (int) $gelombangId : null, $tahap)', $controller);
        self::assertStringNotContainsString('$statusInfo[\'dibuka\'] = true;', $controller);
        self::assertStringContainsString('($tahap7Dibuka ?? false) && $statusKelulusan === \'lulus\'', $view);
        self::assertStringContainsString('in_array($tesBelumLengkap[\'status\'] ?? null, [\'selesai\', \'lulus\', \'diloloskan\'], true)', $controller);
    }
}

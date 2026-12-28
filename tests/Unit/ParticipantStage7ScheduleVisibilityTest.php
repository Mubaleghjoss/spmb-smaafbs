<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ParticipantStage7ScheduleVisibilityTest extends TestCase
{
    public function test_dashboard_hides_stage7_result_when_schedule_is_closed(): void
    {
        $root = dirname(__DIR__, 2);
        $controller = file_get_contents($root . '/app/Http/Controllers/Peserta/DashboardSpmbController.php');
        $view = file_get_contents($root . '/resources/views/peserta/dashboard.blade.php');

        $this->assertStringContainsString("'tahap7Dibuka' => (bool) (\$statusTahapan[7]['dibuka'] ?? false)", $controller);
        $this->assertStringContainsString("@if(\$tahapSaatIni >= 6 && (\$tahap7Dibuka ?? false))", $view);
        $this->assertStringContainsString("(\$item['dibuka'] ?? false) && \$statusKelulusan === 'lulus'", $view);
        $this->assertStringContainsString("!(\$nomor == 7 && !(\$item['dibuka'] ?? false))", $view);
    }

    public function test_stage7_detail_route_checks_wave_schedule_before_rendering(): void
    {
        $root = dirname(__DIR__, 2);
        $controller = file_get_contents($root . '/app/Http/Controllers/Peserta/DashboardSpmbController.php');
        $middleware = file_get_contents($root . '/app/Http/Middleware/PastikanTahapSpmbDibuka.php');

        $this->assertStringContainsString('statusTahap(', $controller);
        $this->assertStringContainsString('(int) $peserta->tahun_ajaran_id', $controller);
        $this->assertStringContainsString("'Pengumuman kelulusan belum dibuka.'", $controller);
        $this->assertStringContainsString('private JadwalAlurService $jadwalAlurService', $middleware);
        $this->assertStringContainsString('if ($nomorTahap !== 7)', $middleware);
        $this->assertStringContainsString('$this->jadwalAlurService->statusTahap(', $middleware);
    }
}

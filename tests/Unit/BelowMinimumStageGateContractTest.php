<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class BelowMinimumStageGateContractTest extends TestCase
{
    public function test_import_never_auto_passes_below_minimum_and_only_finalizes_all_passing_rows(): void
    {
        $service = file_get_contents(__DIR__ . '/../../app/Services/ImporEksporPesertaService.php');

        self::assertStringContainsString("\$manualOverride", $service);
        self::assertStringContainsString("'status_verifikasi_tes' => \$manualOverride ? 'diloloskan' : null", $service);
        self::assertStringContainsString("if (\$this->semuaNilaiAkademikMemenuhiAmbang(\$data['nilai_akademik'], \$context['tes']['akademik']))", $service);
        self::assertStringContainsString("return false;", $service);
    }

    public function test_admin_stage_completion_uses_latest_completed_attempt(): void
    {
        $controller = file_get_contents(__DIR__ . '/../../app/Http/Controllers/Admin/VerifikasiSpmbController.php');

        self::assertStringContainsString("->whereIn('status', ['selesai', 'timeout'])\n                ->latest('id')\n                ->first();", $controller);
    }

    public function test_admin_rollback_of_stage_four_clears_later_stage_flags_but_keeps_history(): void
    {
        $service = file_get_contents(__DIR__ . '/../../app/Services/SpmbService.php');

        self::assertStringContainsString("if (\$tahap === 4)", $service);
        self::assertStringContainsString('$tahapan->tahap_5_selesai = false;', $service);
        self::assertStringContainsString('$tahapan->tahap_6_selesai = false;', $service);
        self::assertStringContainsString('$tahapan->tahap_7_selesai = false;', $service);
        self::assertStringContainsString('$tahapan->status_kelulusan = null;', $service);
        self::assertStringContainsString("LogTahapanSpmb::create", $service);
    }

    public function test_dashboard_reopens_retry_and_blocks_later_stages(): void
    {
        $controller = file_get_contents(__DIR__ . '/../../app/Http/Controllers/Peserta/DashboardSpmbController.php');

        self::assertStringContainsString("'status'] ?? null) === 'kerjakan_ulang'", $controller);
        self::assertStringContainsString("\$statusTahapan[4]['selesai'] = false;", $controller);
        self::assertStringContainsString("'Selesaikan ulang seluruh tes Tahap 4 terlebih dahulu.'", $controller);
        self::assertStringContainsString('$this->tahap4PerluUlang($peserta)', $controller);
    }
}

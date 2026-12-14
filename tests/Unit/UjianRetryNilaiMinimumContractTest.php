<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class UjianRetryNilaiMinimumContractTest extends TestCase
{
    public function test_below_minimum_does_not_require_admin_and_allows_new_attempt(): void
    {
        $service = file_get_contents(__DIR__ . '/../../app/Services/UjianService.php');
        $controller = file_get_contents(__DIR__ . '/../../app/Http/Controllers/UjianController.php');
        $view = file_get_contents(__DIR__ . '/../../resources/views/ujian/index.blade.php');
        $dashboardController = file_get_contents(__DIR__ . '/../../app/Http/Controllers/Peserta/DashboardSpmbController.php');
        $dashboardView = file_get_contents(__DIR__ . '/../../resources/views/peserta/dashboard.blade.php');

        self::assertStringNotContainsString("\$updateData['status_verifikasi_tes'] = 'menunggu';", $service);
        self::assertStringContainsString("->latest('id')", $service);
        self::assertStringContainsString("\$lulus = \$sesiSelesai->nilai >= \$tes->nilai_lulus;", $service);
        self::assertStringContainsString("if (!\$lulus && !\$diloloskan)", $service);
        self::assertStringContainsString("\$status = 'kerjakan_ulang';", $controller);
        self::assertStringContainsString("status'] === 'kerjakan_ulang'", $view);
        self::assertStringContainsString('Kerjakan Ulang', $view);
        self::assertStringContainsString('$item[\'status\'] === \'diloloskan\'', $view);
        self::assertStringContainsString('Diloloskan Admin', $view);
        self::assertStringContainsString("btn-danger w-100", $view);
        self::assertStringContainsString('Nilai ujian akhir belum mencukupi', $view);
        self::assertStringContainsString('Silakan klik <strong>Kerjakan Ulang</strong>', $view);
        self::assertStringContainsString("'aksi' => 'Kerjakan Ulang'", $dashboardController);
        self::assertStringContainsString("'route' => route('ujian.konfirmasi', \$tes)", $dashboardController);
        self::assertStringContainsString('$tesTahap4Items', $dashboardController);
        self::assertStringContainsString('Daftar tes Tahap 4', $dashboardView);
        self::assertStringContainsString("\$ulang ? 'btn-danger'", $dashboardView);
        self::assertStringContainsString("\$lulus ? 'btn-success' : (\$ulang ? 'btn-danger' : (\$selesai ? 'btn-secondary' : 'btn-warning text-dark'))", $dashboardView);
        self::assertStringContainsString("\$selesai ? 'btn-secondary' : 'btn-warning text-dark'", $dashboardView);
        self::assertStringContainsString("\$selesai ? 'check-circle' :", $dashboardView);
        self::assertStringContainsString("'aksi' => 'Mulai Tes'", $dashboardController);
        self::assertStringContainsString("@elseif(\$isMbti)\n                            <a href=\"{{ route('ujian.konfirmasi', \$item['tes']) }}\" class=\"btn btn-warning text-dark w-100\">", $view);
        self::assertStringContainsString("@elseif(\$isProfiling)\n                            <a href=\"{{ route('ujian.konfirmasi', \$item['tes']) }}\" class=\"btn btn-warning text-dark w-100\">", $view);
        self::assertStringContainsString("@elseif(\$isPsikotes)\n                            <a href=\"{{ route('ujian.konfirmasi', \$item['tes']) }}\" class=\"btn btn-warning text-dark w-100\">", $view);
    }

    public function test_retry_keeps_prior_sessions_and_uses_latest_completed_attempt(): void
    {
        $service = file_get_contents(__DIR__ . '/../../app/Services/UjianService.php');
        $controller = file_get_contents(__DIR__ . '/../../app/Http/Controllers/UjianController.php');

        self::assertStringContainsString("->whereIn('status', ['selesai', 'timeout'])\n            ->latest('id')\n            ->first();", $service);
        self::assertStringContainsString("->whereIn('status', ['selesai', 'timeout'])\n                ->latest('id')\n                ->first();", $controller);
        self::assertStringContainsString("\$diloloskan = \$sesiSelesai->status_verifikasi_tes === 'diloloskan';", $service);
    }

    public function test_timeout_is_retryable_without_admin_and_never_advances_stage_four(): void
    {
        $service = file_get_contents(__DIR__ . '/../../app/Services/UjianService.php');
        $controller = file_get_contents(__DIR__ . '/../../app/Http/Controllers/UjianController.php');
        $view = file_get_contents(__DIR__ . '/../../resources/views/ujian/index.blade.php');
        $dashboard = file_get_contents(__DIR__ . '/../../app/Http/Controllers/Peserta/DashboardSpmbController.php');
        $admin = file_get_contents(__DIR__ . '/../../app/Http/Controllers/Admin/VerifikasiSpmbController.php');

        self::assertStringContainsString("if (!\$isTimeout) {", $service);
        self::assertStringContainsString("if (\$sesiTes->status === 'timeout') {\n                return false;", $service);
        self::assertStringContainsString('Anda dapat langsung mengerjakan ulang', $dashboard);
        self::assertStringContainsString("\$status = 'kerjakan_ulang';", $controller);
        self::assertStringContainsString('Sesi timeout dapat langsung diulang tanpa menunggu admin', $view);
        self::assertStringContainsString("->where('status', 'selesai')", $admin);
    }
}

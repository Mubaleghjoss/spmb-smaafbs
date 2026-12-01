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

        self::assertStringNotContainsString("\$updateData['status_verifikasi_tes'] = 'menunggu';", $service);
        self::assertStringContainsString("->latest('id')", $service);
        self::assertStringContainsString("\$lulus = \$sesiSelesai->nilai >= \$tes->nilai_lulus;", $service);
        self::assertStringContainsString("if (!\$lulus && !\$diloloskan)", $service);
        self::assertStringContainsString("\$status = 'kerjakan_ulang';", $controller);
        self::assertStringContainsString("status'] === 'kerjakan_ulang'", $view);
        self::assertStringContainsString('Kerjakan Ulang', $view);
    }

    public function test_retry_keeps_prior_sessions_and_uses_latest_completed_attempt(): void
    {
        $service = file_get_contents(__DIR__ . '/../../app/Services/UjianService.php');
        $controller = file_get_contents(__DIR__ . '/../../app/Http/Controllers/UjianController.php');

        self::assertStringContainsString("->whereIn('status', ['selesai', 'timeout'])\n            ->latest('id')\n            ->first();", $service);
        self::assertStringContainsString("->whereIn('status', ['selesai', 'timeout'])\n                ->latest('id')\n                ->first();", $controller);
        self::assertStringContainsString("\$diloloskan = \$sesiSelesai->status_verifikasi_tes === 'diloloskan';", $service);
    }
}

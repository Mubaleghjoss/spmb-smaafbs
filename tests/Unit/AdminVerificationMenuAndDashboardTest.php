<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class AdminVerificationMenuAndDashboardTest extends TestCase
{
    public function test_admin_menu_links_directly_to_test_verification(): void
    {
        $layout = file_get_contents(__DIR__ . '/../../resources/views/layouts/admin.blade.php');

        self::assertStringContainsString("route('admin.verifikasi.hasil-tes')", $layout);
        self::assertStringContainsString('Verifikasi Hasil Tes', $layout);
    }

    public function test_dashboard_lists_manual_pass_and_retry_states(): void
    {
        $controller = file_get_contents(__DIR__ . '/../../app/Http/Controllers/Peserta/DashboardSpmbController.php');
        $view = file_get_contents(__DIR__ . '/../../resources/views/peserta/dashboard.blade.php');

        self::assertStringContainsString("'status' => 'diloloskan'", $controller);
        self::assertStringContainsString("'aksi' => 'Diloloskan Admin'", $controller);
        self::assertStringContainsString("'aksi' => 'Lulus'", $controller);
        self::assertStringContainsString("'status' => 'kerjakan_ulang'", $controller);
        self::assertStringContainsString('Diloloskan Admin', $view);
        self::assertStringContainsString('Kerjakan Ulang', $view);
        self::assertStringContainsString("\$nomor == 4 && !empty(\$tesTahap4Items ?? [])", $view);
        self::assertStringContainsString("btn-danger", $view);
    }
}

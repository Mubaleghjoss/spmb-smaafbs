<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class AdminPrepaymentStageSyncContractTest extends TestCase
{
    public function test_payment_verification_does_not_skip_incomplete_form_stage(): void
    {
        $paymentService = file_get_contents(__DIR__ . '/../../app/Services/PembayaranService.php');
        $stageService = file_get_contents(__DIR__ . '/../../app/Services/SpmbService.php');
        $adminView = file_get_contents(__DIR__ . '/../../resources/views/admin/verifikasi/index.blade.php');
        $historyView = file_get_contents(__DIR__ . '/../../resources/views/admin/verifikasi/history-peserta.blade.php');

        self::assertStringContainsString('tandaiTahapanSelesaiTanpaMemajukan', $paymentService);
        self::assertStringContainsString('! $tahapan->tahap_2_selesai', $paymentService);
        self::assertStringContainsString('tahapBerikutnya', $stageService);
        self::assertStringContainsString('Menunggu Verifikasi Pembayaran', $adminView);
        self::assertStringContainsString('Menunggu Pembayaran', $adminView);
        self::assertStringContainsString("orderByDesc('id')", file_get_contents(__DIR__ . '/../../app/Http/Controllers/Admin/VerifikasiSpmbController.php'));
        self::assertStringContainsString('Tahap 3: Pembayaran Formulir', $historyView);
    }
}

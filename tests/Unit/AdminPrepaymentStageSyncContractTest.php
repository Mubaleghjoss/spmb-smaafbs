<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class AdminPrepaymentStageSyncContractTest extends TestCase
{
    public function test_stage_two_payment_and_stage_three_form_are_synced_across_admin_views(): void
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
        self::assertStringContainsString("2 => 'Bayar Formulir'", $adminView);
        self::assertStringContainsString("3 => 'Isi Formulir'", $adminView);
        self::assertStringContainsString('Tahap 2: Bayar Formulir', $historyView);
        self::assertStringContainsString('Tahap 3: Isi Formulir SPMB', $historyView);
        self::assertStringContainsString("orderByDesc('id')", file_get_contents(__DIR__ . '/../../app/Http/Controllers/Admin/VerifikasiSpmbController.php'));
    }
}

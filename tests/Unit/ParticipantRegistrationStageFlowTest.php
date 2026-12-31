<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class ParticipantRegistrationStageFlowTest extends TestCase
{
    public function test_new_registration_opens_payment_as_stage_two_and_full_form_as_stage_three(): void
    {
        $registration = file_get_contents(__DIR__.'/../../app/Http/Controllers/PendaftaranController.php');
        $payment = file_get_contents(__DIR__.'/../../app/Http/Controllers/Peserta/PembayaranController.php');
        $form = file_get_contents(__DIR__.'/../../app/Http/Controllers/Peserta/FormulirController.php');
        $dashboard = file_get_contents(__DIR__.'/../../app/Http/Controllers/Peserta/DashboardSpmbController.php');
        $paymentService = file_get_contents(__DIR__.'/../../app/Services/PembayaranService.php');

        self::assertStringContainsString("'tahap_saat_ini' => 2", $registration);
        self::assertStringContainsString("'tahap_1_selesai' => true", $registration);
        self::assertStringContainsString("'tahap_2_selesai' => false", $registration);
        self::assertStringContainsString("'tahap_3_selesai' => false", $registration);
        self::assertStringContainsString('bolehAksesUploadFormulir', $payment);
        self::assertStringContainsString('redirectJikaBelumBayar', $form);
        self::assertStringContainsString('tandaiTahapanSelesaiTanpaMemajukan', $paymentService);
        self::assertStringContainsString("2 => ['internal' => 3", $dashboard);
        self::assertStringContainsString("3 => ['internal' => 2", $dashboard);
        self::assertStringContainsString("'label' => 'Bayar Formulir SPMB'", $dashboard);
        self::assertStringContainsString("'label' => 'Isi Formulir SPMB'", $dashboard);
        self::assertStringContainsString('$tahapan->tahap_saat_ini = 3', $paymentService);
        self::assertStringContainsString('$peserta->tahapanSpmb->tahap_saat_ini = 4', file_get_contents(__DIR__.'/../../app/Services/FormulirSpmbService.php'));
    }
}

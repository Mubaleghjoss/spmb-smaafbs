<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class PrepaymentRegistrationFlowTest extends TestCase
{
    public function test_registration_collects_initial_sambung_and_fee_fields(): void
    {
        $controller = file_get_contents(__DIR__ . '/../../app/Http/Controllers/PendaftaranController.php');
        $view = file_get_contents(__DIR__ . '/../../resources/views/public/daftar.blade.php');

        self::assertStringContainsString("'kelompok' => 'required|string|max:100'", $controller);
        self::assertStringContainsString("'desa' => 'required|string|max:100'", $controller);
        self::assertStringContainsString("'domisili_biaya' => 'required|in:dalam_tangerang_kota,luar_tangerang_kota'", $controller);
        self::assertStringContainsString("'nama_daerah_luar' => \$request->nama_daerah_luar", $controller);
        self::assertStringContainsString('name="kelompok"', $view);
        self::assertStringContainsString('name="desa"', $view);
        self::assertStringContainsString('name="domisili_biaya"', $view);
        self::assertStringContainsString('name="nama_daerah_luar"', $view);
        self::assertStringContainsString('>Daerah <span class="text-danger">*</span>', $view);
        self::assertStringContainsString('>Tangerang Kota</option>', $view);
        self::assertStringContainsString('>Luar Tangerang Kota</option>', $view);
        self::assertStringContainsString('placeholder="Nama daerah selain Tangerang Kota"', $view);
        self::assertStringNotContainsString('Daerah Biaya Formulir', $view);
    }

    public function test_new_registration_can_pay_before_full_form_and_form_is_locked_until_verified(): void
    {
        $paymentController = file_get_contents(__DIR__ . '/../../app/Http/Controllers/Peserta/PembayaranController.php');
        $formController = file_get_contents(__DIR__ . '/../../app/Http/Controllers/Peserta/FormulirController.php');
        $dashboard = file_get_contents(__DIR__ . '/../../resources/views/peserta/dashboard.blade.php');

        self::assertStringContainsString('$this->dataAwalSiapUntukPembayaran($peserta)', $paymentController);
        self::assertStringContainsString("'formulir'", $paymentController);
        self::assertStringContainsString('redirectJikaBelumBayar($peserta)', $formController);
        self::assertStringContainsString('Silakan bayar formulir terlebih dahulu sebelum mengisi formulir lengkap.', $formController);
        self::assertStringContainsString('Bayar Formulir Terlebih Dahulu', $dashboard);
        self::assertStringContainsString('Menunggu Verifikasi Pembayaran', $dashboard);
    }

    public function test_full_form_keeps_initial_sambung_fields_prefilled_from_same_formulir_record(): void
    {
        $view = file_get_contents(__DIR__ . '/../../resources/views/peserta/formulir/isi.blade.php');

        self::assertStringContainsString("old('kelompok', \$formulir?->kelompok)", $view);
        self::assertStringContainsString("old('desa', \$formulir?->desa)", $view);
        self::assertStringContainsString("old('domisili_biaya', \$formulir?->domisili_biaya)", $view);
        self::assertStringContainsString("old('nama_daerah_luar', \$formulir?->nama_daerah_luar)", $view);
    }
}

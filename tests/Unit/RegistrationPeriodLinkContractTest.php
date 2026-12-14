<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class RegistrationPeriodLinkContractTest extends TestCase
{
    public function test_stage_two_links_to_registration_period_settings(): void
    {
        $view = file_get_contents(__DIR__ . '/../../resources/views/admin/pengaturan/alur-jadwal.blade.php');

        self::assertStringContainsString('@if($tahap === 2)', $view);
        self::assertStringContainsString("route('admin.pengaturan.spmb.periode')", $view);
        self::assertStringContainsString('Edit Gelombang Pendaftaran', $view);
    }
}

<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class VerifikasiBadgeTesContractTest extends TestCase
{
    public function test_badge_dan_antrean_verifikasi_mencakup_hasil_tes_menunggu(): void
    {
        $root = dirname(__DIR__, 2);
        $service = file_get_contents($root . '/app/Services/VerifikasiSpmbService.php');

        self::assertStringContainsString("'hasil_tes_menunggu' => \$hasilTesMenunggu", $service);
        self::assertStringContainsString('$totalAntreanMenunggu = $this->queryAntreanMenunggu()->count();', $service);
        self::assertStringNotContainsString('$pembayaranMenunggu\n            + $pelunasanMenunggu', $service);
        self::assertStringContainsString("->where('status_verifikasi_tes', 'menunggu')", $service);
        self::assertStringContainsString('->orWhereNull(\'status_verifikasi_tes\')', $service);
        self::assertStringContainsString("->orWhereHas('sesiTes'", $service);
    }
}

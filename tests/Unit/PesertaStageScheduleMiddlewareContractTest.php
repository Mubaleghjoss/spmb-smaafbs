<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class PesertaStageScheduleMiddlewareContractTest extends TestCase
{
    public function test_stage_access_uses_participant_year_and_wave_schedule(): void
    {
        $middleware = file_get_contents(
            dirname(__DIR__, 2) . '/app/Http/Middleware/PastikanTahapSpmbDibuka.php'
        );

        self::assertStringContainsString('JadwalAlurService', $middleware);
        self::assertStringContainsString('tahun_ajaran_id', $middleware);
        self::assertStringContainsString('gelombang_pendaftaran_id', $middleware);
        self::assertStringContainsString('statusTahap(', $middleware);
        self::assertStringContainsString('$this->pengaturanService->statusAksesTahap($nomorTahap)', $middleware);
        self::assertStringContainsString('$peserta->tahun_ajaran_id', $middleware);
    }
}

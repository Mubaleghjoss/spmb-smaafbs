<?php

use PHPUnit\Framework\TestCase;

class AdminPesertaAllStagesDetailContractTest extends TestCase
{
    public function test_admin_participant_detail_loads_and_renders_all_stage_evidence(): void
    {
        $root = dirname(__DIR__, 2);
        $controller = file_get_contents($root.'/app/Http/Controllers/Admin/PesertaController.php');
        $view = file_get_contents($root.'/resources/views/admin/peserta/show.blade.php');

        $this->assertStringContainsString("'sesiTes.tes'", $controller);
        $this->assertStringContainsString("'sesiTes.verifikator'", $controller);
        $this->assertStringContainsString("'pembayaran.verifikator'", $controller);
        $this->assertStringContainsString('Detail Semua Tahap', $view);
        $this->assertStringContainsString('Tahap 4 — Tes Online', $view);
        $this->assertStringContainsString('Tahap 5 — Wawancara', $view);
        $this->assertStringContainsString('Tahap 6 — Pelunasan', $view);
        $this->assertStringContainsString('Tahap 7 — Kelulusan', $view);
        $this->assertStringContainsString('status_verifikasi_tes', $view);
        $this->assertStringContainsString('hasil_wawancara', $view);
        $this->assertStringContainsString('diverifikasi_pada', $view);
    }
}

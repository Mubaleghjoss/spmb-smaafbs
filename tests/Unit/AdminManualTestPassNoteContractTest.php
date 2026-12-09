<?php

use PHPUnit\Framework\TestCase;

class AdminManualTestPassNoteContractTest extends TestCase
{
    public function test_manual_test_pass_requires_and_displays_admin_note(): void
    {
        $root = dirname(__DIR__, 2);
        $controller = file_get_contents($root.'/app/Http/Controllers/Admin/VerifikasiSpmbController.php');
        $detailView = file_get_contents($root.'/resources/views/admin/hasil/detail-peserta.blade.php');
        $participantView = file_get_contents($root.'/resources/views/admin/peserta/show.blade.php');

        $this->assertStringContainsString("'catatan' => 'required|string|max:500'", $controller);
        $this->assertStringContainsString('catatan_verifikasi', $detailView);
        $this->assertStringContainsString('catatan_verifikasi', $participantView);
        $this->assertStringNotContainsString('$request->catatan ?? \'Diloloskan oleh admin\'', $controller);
    }
}

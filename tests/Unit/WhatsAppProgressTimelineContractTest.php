<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class WhatsAppProgressTimelineContractTest extends TestCase
{
    private function read(string $relative): string
    {
        return file_get_contents(dirname(__DIR__, 2) . '/' . $relative);
    }

    public function test_progress_message_uses_participant_wave_schedule_and_next_timeline(): void
    {
        $service = $this->read('app/Services/WhatsAppProgressMessageService.php');
        $controller = $this->read('app/Http/Controllers/Admin/VerifikasiSpmbController.php');
        $view = $this->read('resources/views/admin/verifikasi/index.blade.php');

        $this->assertStringContainsString('class WhatsAppProgressMessageService', $service);
        $this->assertStringContainsString('jadwalGelombang', $service);
        $this->assertStringContainsString('gelombang_pendaftaran_id', $service);
        $this->assertStringContainsString('TIMELINE TAHAP BERIKUTNYA', $service);
        $this->assertStringContainsString('Jadwal belum ditentukan oleh panitia', $service);
        $this->assertStringContainsString('Silakan membuka dashboard peserta untuk melanjutkan proses pendaftaran:', $service);
        $this->assertStringContainsString('https://seleksi.smaafbs.sch.id/peserta/login', $service);
        $this->assertStringContainsString('WhatsAppProgressMessageService', $view);
        $this->assertStringContainsString("'tahunAjaran', 'gelombangPendaftaran'", $controller);
    }

    public function test_progress_message_remains_review_before_send(): void
    {
        $view = $this->read('resources/views/admin/verifikasi/index.blade.php');

        $this->assertStringContainsString('wa.me/', $view);
        $this->assertStringContainsString('target="_blank"', $view);
        $this->assertStringNotContainsString('fetch(', $view);
        $this->assertStringNotContainsString('axios.', $view);
    }
}

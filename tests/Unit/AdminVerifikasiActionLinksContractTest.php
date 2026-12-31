<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class AdminVerifikasiActionLinksContractTest extends TestCase
{
    private function viewSource(): string
    {
        return file_get_contents(dirname(__DIR__, 2) . '/resources/views/admin/verifikasi/index.blade.php');
    }

    public function test_empty_stage_actions_are_links_to_their_verification_pages(): void
    {
        $view = $this->viewSource();

        self::assertStringContainsString("route('admin.verifikasi.formulir')", $view);
        self::assertStringContainsString("route('admin.verifikasi.pembayaran-formulir')", $view);
        self::assertStringContainsString('route(\'admin.hasil.detail-peserta-rekap\', $p->id)', $view);
        self::assertStringContainsString('route(\'admin.verifikasi.wawancara.form\', $p)', $view);
        self::assertStringContainsString("route('admin.verifikasi.pelunasan')", $view);
        self::assertStringContainsString("route('admin.verifikasi.kelulusan')", $view);
    }

    public function test_action_labels_are_not_rendered_as_non_clickable_button_spans(): void
    {
        $view = $this->viewSource();

        self::assertStringNotContainsString('><i class="bi bi-file-earmark-x me-1"></i>Belum Isi Formulir</span>', $view);
        self::assertStringNotContainsString('><i class="bi bi-credit-card me-1"></i>Belum Upload Bukti</span>', $view);
        self::assertStringNotContainsString('><i class="bi bi-journal-x me-1"></i>Belum Tes</span>', $view);
    }

    public function test_antrean_verifikasi_default_nonaktif_dan_bisa_diaktifkan(): void
    {
        $view = $this->viewSource();
        $controller = file_get_contents(dirname(__DIR__, 2) . '/app/Http/Controllers/Admin/VerifikasiSpmbController.php');

        self::assertStringContainsString('name="antrean"', $view);
        self::assertStringContainsString('type="checkbox"', $view);
        self::assertStringContainsString('$request->boolean(\'antrean\', false)', $controller);
        self::assertStringContainsString('value="1"', $view);
        self::assertStringContainsString('value="0"', $view);
    }

    public function test_stage_cards_keep_full_stage_list_mode_by_default(): void
    {
        $view = $this->viewSource();

        self::assertStringContainsString("route('admin.verifikasi.index', ['antrean' => 0])", $view);
        self::assertStringContainsString("route('admin.verifikasi.index', ['tahap' => \$i, 'antrean' => 0])", $view);
    }

    public function test_action_buttons_are_aligned_to_the_left(): void
    {
        self::assertStringContainsString('class="d-flex gap-1 justify-content-start flex-wrap"', $this->viewSource());
        self::assertStringNotContainsString('class="d-flex gap-1 justify-content-center flex-wrap"', $this->viewSource());
    }

    public function test_review_button_uses_same_interview_completion_contract_as_badge(): void
    {
        $view = $this->viewSource();

        self::assertStringContainsString('$wawancara?->isLengkapUntukReview()', $view);
        self::assertSame(2, substr_count($view, '$wawancara?->isLengkapUntukReview()'));
    }

    public function test_interview_action_exposes_missing_components_instead_of_false_review_status(): void
    {
        $view = $this->viewSource();

        self::assertStringContainsString('kekuranganUntukReview()', $view);
        self::assertStringContainsString('Belum: {{ implode(\', \'', $view);
        self::assertStringContainsString('Belum Isi Wawancara', $view);
        self::assertStringContainsString('Tes Pegon', $view);
        self::assertStringContainsString('Rekaman Bacaan Quran', $view);
    }

}

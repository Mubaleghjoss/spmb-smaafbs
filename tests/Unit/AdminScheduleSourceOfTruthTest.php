<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class AdminScheduleSourceOfTruthTest extends TestCase
{
    public function test_legacy_schedule_pages_use_the_central_schedule_editor(): void
    {
        $root = dirname(__DIR__, 2);
        $controller = file_get_contents($root . '/app/Http/Controllers/Admin/PengaturanController.php');
        $partial = file_get_contents($root . '/resources/views/admin/pengaturan/partials/jadwal-tahap.blade.php');
        $spmb = file_get_contents($root . '/resources/views/admin/pengaturan/spmb.blade.php');
        $wawancara = file_get_contents($root . '/resources/views/admin/pengaturan/wawancara.blade.php');
        $kwitansi = file_get_contents($root . '/resources/views/admin/pengaturan/template-kwitansi.blade.php');

        $this->assertStringContainsString('JadwalAlurService $jadwalAlur', $controller);
        $this->assertStringContainsString('jadwalTerpusatUntukAdmin', $controller);
        $this->assertStringContainsString("'terpusat' => true", $spmb);
        $this->assertStringContainsString("'terpusat' => true", $wawancara);
        $this->assertStringContainsString("'terpusat' => true", $kwitansi);
        $this->assertStringContainsString("route('admin.alur-jadwal.index'", $partial);
        $this->assertStringContainsString('$terpusat', $partial);
        $this->assertStringNotContainsString('simpanJadwalTahap(5, $jadwal)', $controller);
        $this->assertStringNotContainsString('simpanJadwalTahap(6, $jadwal)', $controller);
    }

    public function test_central_editor_preserves_year_and_wave_in_its_links(): void
    {
        $root = dirname(__DIR__, 2);
        $controller = file_get_contents($root . '/app/Http/Controllers/Admin/AlurJadwalController.php');
        $view = file_get_contents($root . '/resources/views/admin/pengaturan/alur-jadwal.blade.php');

        $this->assertStringContainsString("'tahun_ajaran' => \$tahunAjaranId", $view);
        $this->assertStringContainsString("'tahun_ajaran' => \$validated['tahun_ajaran_id']", $controller);
    }

    public function test_central_editor_can_clear_opening_and_closing_times(): void
    {
        $root = dirname(__DIR__, 2);
        $view = file_get_contents($root . '/resources/views/admin/pengaturan/alur-jadwal.blade.php');

        $this->assertStringContainsString('title="Kosongkan jam buka"', $view);
        $this->assertStringContainsString('title="Kosongkan jam tutup"', $view);
        $this->assertStringContainsString("waktu_mulai = ''", $view);
        $this->assertStringContainsString("waktu_selesai = ''", $view);
    }

    public function test_all_admin_schedule_pages_reuse_the_selected_wave_context(): void
    {
        $root = dirname(__DIR__, 2);
        $alurController = file_get_contents($root . '/app/Http/Controllers/Admin/AlurJadwalController.php');
        $pengaturanController = file_get_contents($root . '/app/Http/Controllers/Admin/PengaturanController.php');

        $this->assertStringContainsString("admin_alur_jadwal_gelombang_id", $alurController);
        $this->assertStringContainsString("session('admin_alur_jadwal_gelombang_id')", $pengaturanController);
        $this->assertStringContainsString("->where('tahun_ajaran_id', \$tahunAjaranId)", $pengaturanController);
    }
}

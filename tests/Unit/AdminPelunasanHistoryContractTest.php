<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class AdminPelunasanHistoryContractTest extends TestCase
{
    public function test_tahap_enam_membuka_bukti_langsung_dan_history_menampilkan_keterangan_penolakan(): void
    {
        $root = dirname(__DIR__, 2);
        $index = file_get_contents($root . '/resources/views/admin/verifikasi/index.blade.php');
        $history = file_get_contents($root . '/resources/views/admin/verifikasi/history-peserta.blade.php');
        $controller = file_get_contents($root . '/app/Http/Controllers/Admin/VerifikasiSpmbController.php');

        self::assertStringContainsString("Storage::url(\$pelunasan->bukti_file)", $index);
        self::assertStringContainsString('target="_blank" rel="noopener"', $index);
        self::assertStringContainsString('class="btn btn-sm btn-{{ $pelunasan->status === \'menunggu\' ? \'warning\' : \'outline-success\' }}"', $index);
        self::assertStringContainsString('$pelunasan->catatan', $history);
        self::assertStringContainsString('Keterangan Penolakan', $history);
        self::assertStringContainsString("'pembayaran' => fn (\$query) => \$query->orderByDesc('id')", $controller);
    }
}
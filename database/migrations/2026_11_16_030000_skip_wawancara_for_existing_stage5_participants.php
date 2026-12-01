<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('tahapan_spmb')
            ->where('tahap_saat_ini', 5)
            ->update([
                'tahap_4_selesai' => true,
                'tahap_5_selesai' => true,
                'tahap_saat_ini' => 6,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Tidak dibalik otomatis karena status sebelum backfill tidak dapat
        // dibedakan dengan aman dari peserta yang memang sudah menyelesaikan
        // Tahap 5 melalui alur lama.
    }
};
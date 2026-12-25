<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE permintaan_logistik MODIFY status ENUM('draft','diajukan','disetujui','disetujui_sebagian','ditolak','dibatalkan','didistribusikan') NOT NULL DEFAULT 'draft'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        if (DB::table('permintaan_logistik')->where('status', 'draft')->exists()) {
            throw new RuntimeException('Migration tidak dapat dibatalkan selama data draft masih tersimpan.');
        }

        DB::statement("ALTER TABLE permintaan_logistik MODIFY status ENUM('diajukan','disetujui','disetujui_sebagian','ditolak','dibatalkan','didistribusikan') NOT NULL DEFAULT 'diajukan'");
    }
};

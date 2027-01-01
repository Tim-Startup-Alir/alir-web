<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mutasi_stok', function (Blueprint $table) {
            $table->string('status_konfirmasi', 20)->default('dikonfirmasi')->index();
            $table->foreignId('dikonfirmasi_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('dikonfirmasi_pada')->nullable();
            $table->string('alasan_penolakan', 2000)->nullable();
        });

        DB::table('mutasi_stok')->whereNull('status_konfirmasi')->update([
            'status_konfirmasi' => 'dikonfirmasi',
        ]);
    }

    public function down(): void
    {
        Schema::table('mutasi_stok', function (Blueprint $table) {
            $table->dropForeign(['dikonfirmasi_oleh']);
            $table->dropIndex(['status_konfirmasi']);
            $table->dropColumn([
                'status_konfirmasi',
                'dikonfirmasi_oleh',
                'dikonfirmasi_pada',
                'alasan_penolakan',
            ]);
        });
    }
};

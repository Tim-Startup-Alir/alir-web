<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('permintaan_logistik', function (Blueprint $table) {
            $table->string('kode_permintaan', 30)->nullable()->unique();
        });

        DB::table('permintaan_logistik')
            ->select(['id'])
            ->whereNull('kode_permintaan')
            ->orderBy('id')
            ->chunkById(100, function ($permintaan) {
                foreach ($permintaan as $item) {
                    DB::table('permintaan_logistik')
                        ->where('id', $item->id)
                        ->update([
                            'kode_permintaan' => 'LOG-'.str_pad((string) $item->id, 6, '0', STR_PAD_LEFT),
                        ]);
                }
            });

        Schema::table('permintaan_logistik', function (Blueprint $table) {
            $table->string('kode_permintaan', 30)->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('permintaan_logistik', function (Blueprint $table) {
            $table->dropUnique(['kode_permintaan']);
            $table->dropColumn('kode_permintaan');
        });
    }
};

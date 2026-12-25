<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kabar_whatsapp', function (Blueprint $table) {
            $table->string('status_pengiriman', 30)->default('menunggu_konfirmasi')->after('pesan');
            $table->timestamp('dibuka_pada')->nullable()->after('status_pengiriman');
            $table->timestamp('dikirim_pada')->nullable()->change();
        });

        DB::table('kabar_whatsapp')->update([
            'dibuka_pada' => DB::raw('dikirim_pada'),
            'dikirim_pada' => null,
            'status_pengiriman' => 'menunggu_konfirmasi',
        ]);
        DB::table('laporan_banjir')->whereIn('id', DB::table('kabar_whatsapp')->select('laporan_banjir_id')->distinct())
            ->update(['sudah_dikabari' => false]);
    }

    public function down(): void
    {
        DB::table('kabar_whatsapp')->whereNull('dikirim_pada')->update([
            'dikirim_pada' => DB::raw('COALESCE(dibuka_pada, CURRENT_TIMESTAMP)'),
        ]);

        Schema::table('kabar_whatsapp', function (Blueprint $table) {
            $table->dropColumn(['status_pengiriman', 'dibuka_pada']);
            $table->timestamp('dikirim_pada')->nullable(false)->change();
        });
    }
};

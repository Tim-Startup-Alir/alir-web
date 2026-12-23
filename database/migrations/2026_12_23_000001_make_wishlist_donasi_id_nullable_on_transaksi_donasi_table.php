<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transaksi_donasi', function (Blueprint $table) {
            $table->dropForeign(['wishlist_donasi_id']);
        });

        Schema::table('transaksi_donasi', function (Blueprint $table) {
            $table->foreignId('wishlist_donasi_id')->nullable()->change();
            $table->foreign('wishlist_donasi_id')
                ->references('id')
                ->on('wishlist_donasi')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('transaksi_donasi', function (Blueprint $table) {
            $table->dropForeign(['wishlist_donasi_id']);
        });

        Schema::table('transaksi_donasi', function (Blueprint $table) {
            $table->foreignId('wishlist_donasi_id')->nullable(false)->change();
            $table->foreign('wishlist_donasi_id')
                ->references('id')
                ->on('wishlist_donasi')
                ->restrictOnDelete();
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alokasi_donasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaksi_donasi_id')->constrained('transaksi_donasi')->restrictOnDelete();
            $table->foreignId('wishlist_donasi_id')->constrained('wishlist_donasi')->restrictOnDelete();
            $table->foreignId('dialokasikan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('nominal'); // rupiah
            $table->boolean('otomatis')->default(false);
            $table->string('catatan')->nullable();
            $table->timestamps();

            $table->index(['transaksi_donasi_id', 'wishlist_donasi_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alokasi_donasi');
    }
};

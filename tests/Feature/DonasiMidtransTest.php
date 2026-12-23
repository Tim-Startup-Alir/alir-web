<?php

use App\Models\AuditLog;
use App\Models\KomunitasRelawan;
use App\Models\TransaksiDonasi;
use Database\Seeders\KomunitasDefaultSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([WilayahSeeder::class, UserSeeder::class, KomunitasDefaultSeeder::class]);
    config([
        'services.midtrans.server_key' => 'SB-Mid-server-TESTKEY123',
        'services.midtrans.client_key' => 'SB-Mid-client-TESTKEY123',
        'services.midtrans.is_production' => false,
        'services.midtrans.snap_js_url' => 'https://app.sandbox.midtrans.com/snap/snap.js',
        'services.midtrans.snap_api_url' => 'https://app.sandbox.midtrans.com/snap/v1/transactions',
    ]);
});

test('pbi-020 halaman donasi menampilkan wishlist aktif, opsi donasi umum, dan script midtrans sandbox', function () {
    $komunitas = KomunitasRelawan::firstOrFail();
    $wishlist = $komunitas->wishlistDonasi()->create([
        'nama_barang' => 'Beras 5 kg',
        'urgensi' => 'kritis',
        'harga_satuan' => 68000,
        'target_jumlah' => 20,
        'satuan' => 'paket',
        'kategori' => 'pangan',
        'status' => 'aktif',
        'tenggat' => '2026-12-30',
    ]);

    $this->get(route('donasi'))
        ->assertOk()
        ->assertSee('Beras 5 kg')
        ->assertSee('Donasi Umum')
        ->assertSee('https://app.sandbox.midtrans.com/snap/snap.js')
        ->assertSee('SB-Mid-client-TESTKEY123')
        ->assertSee((string) $wishlist->id);
});

test('pbi-020 donatur dapat berdonasi ke wishlist dengan status menunggu pembayaran dan snap token sandbox', function () {
    $komunitas = KomunitasRelawan::firstOrFail();
    $wishlist = $komunitas->wishlistDonasi()->create([
        'nama_barang' => 'Selimut Tebal',
        'urgensi' => 'mendesak',
        'harga_satuan' => 85000,
        'target_jumlah' => 15,
        'satuan' => 'set',
        'kategori' => 'sandang',
        'status' => 'aktif',
        'tenggat' => '2026-12-30',
    ]);

    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-token-wishlist-001',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-wishlist-001',
        ], 201),
    ]);

    $response = $this->postJson(route('donasi.store'), [
        'jenis_donasi' => 'wishlist',
        'wishlist_donasi_id' => $wishlist->id,
        'nominal' => 170000,
        'anonim' => false,
        'nama' => 'Budi Santoso',
    ]);

    $response->assertCreated()
        ->assertJson([
            'ok' => true,
            'status' => 'pending',
            'status_label' => 'Menunggu Pembayaran',
            'snap_token' => 'snap-token-wishlist-001',
            'is_production' => false,
        ]);

    $transaksi = TransaksiDonasi::first();
    expect($transaksi)->not->toBeNull()
        ->and($transaksi->wishlist_donasi_id)->toBe($wishlist->id)
        ->and($transaksi->nominal)->toBe(170000)
        ->and($transaksi->nama)->toBe('Budi Santoso')
        ->and($transaksi->anonim)->toBeFalse()
        ->and($transaksi->status_pembayaran)->toBe('pending')
        ->and($transaksi->snap_token)->toBe('snap-token-wishlist-001');

    expect(AuditLog::where('aksi', 'donasi.buat')->where('subjek_id', $transaksi->id)->exists())->toBeTrue();
});

test('pbi-020 donatur dapat memilih donasi umum dengan opsi anonim', function () {
    Http::fake([
        'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
            'token' => 'snap-token-umum-001',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-umum-001',
        ], 201),
    ]);

    $response = $this->postJson(route('donasi.store'), [
        'jenis_donasi' => 'umum',
        'nominal' => 50000,
        'anonim' => true,
        'nama' => null,
    ]);

    $response->assertCreated()
        ->assertJson([
            'ok' => true,
            'status' => 'pending',
            'status_label' => 'Menunggu Pembayaran',
            'snap_token' => 'snap-token-umum-001',
        ]);

    $transaksi = TransaksiDonasi::first();
    expect($transaksi)->not->toBeNull()
        ->and($transaksi->wishlist_donasi_id)->toBeNull()
        ->and($transaksi->anonim)->toBeTrue()
        ->and($transaksi->namaTampil())->toBe('Anonim')
        ->and($transaksi->status_pembayaran)->toBe('pending');
});

test('pbi-020 donasi di bawah nominal minimum atau tanpa nama saat tidak anonim ditolak', function () {
    $this->postJson(route('donasi.store'), [
        'jenis_donasi' => 'umum',
        'nominal' => 5000,
        'anonim' => true,
    ])->assertUnprocessable()->assertJsonValidationErrors('nominal');

    $this->postJson(route('donasi.store'), [
        'jenis_donasi' => 'umum',
        'nominal' => 25000,
        'anonim' => false,
        'nama' => '',
    ])->assertUnprocessable()->assertJsonValidationErrors('nama');

    expect(TransaksiDonasi::count())->toBe(0);
});

test('pbi-020 donasi ke wishlist yang sudah ditutup ditolak', function () {
    $komunitas = KomunitasRelawan::firstOrFail();
    $wishlist = $komunitas->wishlistDonasi()->create([
        'nama_barang' => 'Pompa Air',
        'urgensi' => 'kritis',
        'harga_satuan' => 2000000,
        'target_jumlah' => 2,
        'satuan' => 'unit',
        'kategori' => 'papan',
        'status' => 'ditutup',
        'tenggat' => '2026-12-30',
    ]);

    $this->postJson(route('donasi.store'), [
        'jenis_donasi' => 'wishlist',
        'wishlist_donasi_id' => $wishlist->id,
        'nominal' => 50000,
        'anonim' => true,
    ])->assertUnprocessable();

    expect(TransaksiDonasi::count())->toBe(0);
});

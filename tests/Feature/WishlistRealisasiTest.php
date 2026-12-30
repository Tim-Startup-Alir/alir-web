<?php

use App\Models\AuditLog;
use App\Models\KomunitasRelawan;
use App\Models\RealisasiPembelian;
use App\Models\TransaksiDonasi;
use App\Models\WishlistDonasi;
use Database\Seeders\KomunitasDefaultSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    $this->seed([WilayahSeeder::class, UserSeeder::class, KomunitasDefaultSeeder::class]);
    KomunitasRelawan::query()->with('user')->get()->each(fn ($k) => $k->user?->update(['wajib_ganti_sandi' => false]));
});

test('pbi-019 komunitas dapat memposting wishlist dengan nama item, jumlah, target dana > 0, dan tenggat', function () {
    $komunitas = KomunitasRelawan::whereHas('wilayah', fn ($q) => $q->where('nama_kelurahan', 'Tirto'))->firstOrFail();

    $response = $this->actingAs($komunitas->user)->post(route('komunitas.wishlist.store'), [
        'nama_barang' => 'Beras 5 kg',
        'kategori' => 'pangan',
        'urgensi' => 'kritis',
        'target_jumlah' => 20,
        'satuan' => 'paket',
        'harga_satuan' => 65000,
        'tenggat' => '2026-12-30',
        'gambar' => UploadedFile::fake()->image('beras.jpg', 400, 400),
    ]);

    $wishlist = WishlistDonasi::first();
    expect($wishlist)->not->toBeNull();
    $response->assertRedirect(route('komunitas.wishlist.show', $wishlist));

    expect($wishlist->nama_barang)->toBe('Beras 5 kg')
        ->and($wishlist->target_jumlah)->toBe(20)
        ->and($wishlist->target_dana)->toBe(1300000)
        ->and($wishlist->tenggat->toDateString())->toBe('2026-12-30')
        ->and($wishlist->status)->toBe('aktif');

    Storage::disk('local')->assertExists($wishlist->gambar_path);
    expect(AuditLog::where('aksi', 'wishlist.buat')->where('subjek_id', $wishlist->id)->exists())->toBeTrue();
});

test('pbi-019 target dana atau jumlah nol atau negatif ditolak saat memposting wishlist', function () {
    $komunitas = KomunitasRelawan::whereHas('wilayah', fn ($q) => $q->where('nama_kelurahan', 'Tirto'))->firstOrFail();

    $this->actingAs($komunitas->user)
        ->from(route('komunitas.wishlist.create'))
        ->post(route('komunitas.wishlist.store'), [
            'nama_barang' => 'Selimut Tebal',
            'kategori' => 'sandang',
            'urgensi' => 'mendesak',
            'target_jumlah' => 10,
            'satuan' => 'pcs',
            'harga_satuan' => 0,
            'tenggat' => '2026-12-30',
        ])
        ->assertSessionHasErrors('harga_satuan');

    $this->actingAs($komunitas->user)
        ->from(route('komunitas.wishlist.create'))
        ->post(route('komunitas.wishlist.store'), [
            'nama_barang' => 'Selimut Tebal',
            'kategori' => 'sandang',
            'urgensi' => 'mendesak',
            'target_jumlah' => 0,
            'satuan' => 'pcs',
            'harga_satuan' => 50000,
            'tenggat' => '2026-12-30',
        ])
        ->assertSessionHasErrors('target_jumlah');

    expect(WishlistDonasi::count())->toBe(0);
});

test('pbi-019 wishlist yang belum menerima donasi dapat dihapus sedangkan yang sudah menerima donasi hanya bisa ditutup', function () {
    $komunitas = KomunitasRelawan::whereHas('wilayah', fn ($q) => $q->where('nama_kelurahan', 'Tirto'))->firstOrFail();

    $tanpaDonasi = $komunitas->wishlistDonasi()->create([
        'nama_barang' => 'Air Mineral',
        'urgensi' => 'normal',
        'harga_satuan' => 45000,
        'target_jumlah' => 10,
        'satuan' => 'dus',
        'kategori' => 'pangan',
        'status' => 'aktif',
        'tenggat' => '2026-12-30',
    ]);

    $this->actingAs($komunitas->user)
        ->delete(route('komunitas.wishlist.destroy', $tanpaDonasi))
        ->assertRedirect(route('komunitas.wishlist.index'))
        ->assertSessionHas('success');

    expect(WishlistDonasi::find($tanpaDonasi->id))->toBeNull();

    $berdonasi = $komunitas->wishlistDonasi()->create([
        'nama_barang' => 'Matras Lipat',
        'urgensi' => 'mendesak',
        'harga_satuan' => 100000,
        'target_jumlah' => 10,
        'satuan' => 'unit',
        'kategori' => 'papan',
        'status' => 'aktif',
        'tenggat' => '2026-12-30',
    ]);

    TransaksiDonasi::create([
        'wishlist_donasi_id' => $berdonasi->id,
        'order_id' => 'ALR-TEST-001',
        'nama' => 'Donatur Uji',
        'nominal' => 250000,
        'anonim' => false,
        'metode_pembayaran' => 'qris',
        'status_pembayaran' => 'berhasil',
        'waktu_bayar' => now(),
    ]);

    $this->actingAs($komunitas->user)
        ->from(route('komunitas.wishlist.show', $berdonasi))
        ->delete(route('komunitas.wishlist.destroy', $berdonasi))
        ->assertSessionHas('error');

    expect(WishlistDonasi::find($berdonasi->id))->not->toBeNull();

    $this->actingAs($komunitas->user)
        ->patch(route('komunitas.wishlist.tutup', $berdonasi))
        ->assertRedirect(route('komunitas.wishlist.show', $berdonasi))
        ->assertSessionHas('success');

    expect($berdonasi->fresh()->status)->toBe('ditutup');
    expect(AuditLog::where('aksi', 'wishlist.tutup')->where('subjek_id', $berdonasi->id)->exists())->toBeTrue();
});

test('pbi-019 realisasi pembelian mencatat nota dan menolak total pembelian melebihi dana terkumpul', function () {
    $komunitas = KomunitasRelawan::whereHas('wilayah', fn ($q) => $q->where('nama_kelurahan', 'Tirto'))->firstOrFail();

    $wishlist = $komunitas->wishlistDonasi()->create([
        'nama_barang' => 'Paket Sembako',
        'urgensi' => 'kritis',
        'harga_satuan' => 100000,
        'target_jumlah' => 10,
        'satuan' => 'paket',
        'kategori' => 'pangan',
        'status' => 'aktif',
        'tenggat' => '2026-12-30',
    ]);

    TransaksiDonasi::create([
        'wishlist_donasi_id' => $wishlist->id,
        'order_id' => 'ALR-TEST-002',
        'nama' => 'Donatur Pertama',
        'nominal' => 300000,
        'anonim' => false,
        'metode_pembayaran' => 'va_bca',
        'status_pembayaran' => 'berhasil',
        'waktu_bayar' => now(),
    ]);

    // Transaksi pending tidak boleh dihitung sebagai dana terkumpul
    TransaksiDonasi::create([
        'wishlist_donasi_id' => $wishlist->id,
        'order_id' => 'ALR-TEST-003',
        'nama' => 'Donatur Pending',
        'nominal' => 500000,
        'anonim' => false,
        'metode_pembayaran' => 'qris',
        'status_pembayaran' => 'pending',
    ]);

    // Realisasi pertama: 2 x 100.000 = 200.000 (lolos, sisa 100.000)
    $this->actingAs($komunitas->user)
        ->post(route('komunitas.wishlist.realisasi.store', $wishlist), [
            'nama_barang' => 'Paket Sembako Tahap 1',
            'jumlah' => 2,
            'harga_satuan' => 100000,
            'tanggal' => '2026-12-23',
            'vendor' => 'Toko Berkah',
            'nomor_invoice' => 'INV-001',
            'foto_nota' => UploadedFile::fake()->image('nota1.jpg', 600, 800),
        ])
        ->assertRedirect(route('komunitas.wishlist.show', $wishlist))
        ->assertSessionHas('success');

    $realisasi = RealisasiPembelian::first();
    expect($realisasi)->not->toBeNull()
        ->and($realisasi->total)->toBe(200000);
    Storage::disk('local')->assertExists($realisasi->foto_nota_path);

    // Realisasi kedua: 2 x 60.000 = 120.000 > sisa 100.000 (harus ditolak & file dibersihkan)
    $jumlahFileSebelum = count(Storage::disk('local')->allFiles('realisasi-pembelian'));

    $this->actingAs($komunitas->user)
        ->from(route('komunitas.wishlist.show', $wishlist))
        ->post(route('komunitas.wishlist.realisasi.store', $wishlist), [
            'nama_barang' => 'Paket Sembako Tahap 2',
            'jumlah' => 2,
            'harga_satuan' => 60000,
            'tanggal' => '2026-12-23',
            'foto_nota' => UploadedFile::fake()->image('nota2.png', 600, 800),
        ])
        ->assertSessionHasErrors('realisasi');

    expect(RealisasiPembelian::count())->toBe(1)
        ->and(count(Storage::disk('local')->allFiles('realisasi-pembelian')))->toBe($jumlahFileSebelum);

    // Foto nota bisa diakses pemilik, ditolak untuk komunitas lain
    $this->actingAs($komunitas->user)
        ->get(route('komunitas.wishlist.realisasi.nota', [$wishlist, $realisasi]))
        ->assertOk();

    $komunitasLain = KomunitasRelawan::whereHas('wilayah', fn ($q) => $q->where('nama_kelurahan', 'Degayu'))->firstOrFail();
    $this->actingAs($komunitasLain->user)
        ->get(route('komunitas.wishlist.realisasi.nota', [$wishlist, $realisasi]))
        ->assertForbidden();
});

test('pbi-019 komunitas lain tidak dapat mengakses atau memodifikasi wishlist komunitas lain', function () {
    $tirto = KomunitasRelawan::whereHas('wilayah', fn ($q) => $q->where('nama_kelurahan', 'Tirto'))->firstOrFail();
    $degayu = KomunitasRelawan::whereHas('wilayah', fn ($q) => $q->where('nama_kelurahan', 'Degayu'))->firstOrFail();

    $wishlist = $tirto->wishlistDonasi()->create([
        'nama_barang' => 'Tenda Pengungsian',
        'urgensi' => 'kritis',
        'harga_satuan' => 1500000,
        'target_jumlah' => 2,
        'satuan' => 'unit',
        'kategori' => 'papan',
        'status' => 'aktif',
        'tenggat' => '2026-12-30',
    ]);

    $this->actingAs($degayu->user)
        ->get(route('komunitas.wishlist.show', $wishlist))
        ->assertForbidden();

    $this->actingAs($degayu->user)
        ->patch(route('komunitas.wishlist.tutup', $wishlist))
        ->assertForbidden();

    $this->actingAs($degayu->user)
        ->delete(route('komunitas.wishlist.destroy', $wishlist))
        ->assertForbidden();
});

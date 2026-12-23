<?php

use App\Models\AlokasiDonasi;
use App\Models\AuditLog;
use App\Models\KomunitasRelawan;
use App\Models\TransaksiDonasi;
use App\Models\User;
use Database\Seeders\KomunitasDefaultSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([WilayahSeeder::class, UserSeeder::class, KomunitasDefaultSeeder::class]);
    config(['services.midtrans.server_key' => 'SB-Mid-server-TESTKEY123']);
});

function buatSignatureMidtrans(string $orderId, string $statusCode, string $grossAmount, string $serverKey = 'SB-Mid-server-TESTKEY123'): string
{
    return hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);
}

test('pbi-021 notifikasi webhook dengan signature tidak valid diabaikan dan dicatat', function () {
    $transaksi = TransaksiDonasi::create([
        'wishlist_donasi_id' => null,
        'order_id' => 'ALR-DON-20261223-SIG001',
        'nama' => 'Donatur Uji',
        'nominal' => 100000,
        'anonim' => false,
        'status_pembayaran' => 'pending',
    ]);

    $this->postJson(route('midtrans.webhook'), [
        'order_id' => $transaksi->order_id,
        'status_code' => '200',
        'gross_amount' => '100000.00',
        'transaction_status' => 'settlement',
        'signature_key' => 'signature-palsu-tidak-valid',
    ])->assertForbidden();

    expect($transaksi->fresh()->status_pembayaran)->toBe('pending');
    expect(AuditLog::where('aksi', 'donasi.webhook_tidak_valid')->where('subjek_id', $transaksi->id)->exists())->toBeTrue();
});

test('pbi-021 webhook valid menandai transaksi gagal atau kedaluwarsa sesuai status midtrans', function () {
    $gagal = TransaksiDonasi::create([
        'wishlist_donasi_id' => null,
        'order_id' => 'ALR-DON-20261223-FAIL01',
        'nama' => 'Donatur Gagal',
        'nominal' => 50000,
        'anonim' => false,
        'status_pembayaran' => 'pending',
    ]);

    $this->postJson(route('midtrans.webhook'), [
        'order_id' => $gagal->order_id,
        'status_code' => '202',
        'gross_amount' => '50000.00',
        'transaction_status' => 'deny',
        'payment_type' => 'credit_card',
        'signature_key' => buatSignatureMidtrans($gagal->order_id, '202', '50000.00'),
    ])->assertOk();

    expect($gagal->fresh()->status_pembayaran)->toBe('gagal');

    $kedaluwarsa = TransaksiDonasi::create([
        'wishlist_donasi_id' => null,
        'order_id' => 'ALR-DON-20261223-EXP001',
        'nama' => 'Donatur Exp',
        'nominal' => 75000,
        'anonim' => false,
        'status_pembayaran' => 'pending',
    ]);

    $this->postJson(route('midtrans.webhook'), [
        'order_id' => $kedaluwarsa->order_id,
        'status_code' => '202',
        'gross_amount' => '75000.00',
        'transaction_status' => 'expire',
        'payment_type' => 'bank_transfer',
        'signature_key' => buatSignatureMidtrans($kedaluwarsa->order_id, '202', '75000.00'),
    ])->assertOk();

    expect($kedaluwarsa->fresh()->status_pembayaran)->toBe('kedaluwarsa');
});

test('pbi-021 donasi wishlist berhasil dialokasikan otomatis menaikkan progres dan tampil di daftar donatur publik tanpa kontak', function () {
    $komunitas = KomunitasRelawan::firstOrFail();
    $wishlist = $komunitas->wishlistDonasi()->create([
        'nama_barang' => 'Air Mineral',
        'urgensi' => 'kritis',
        'harga_satuan' => 50000,
        'target_jumlah' => 2,
        'satuan' => 'dus',
        'kategori' => 'pangan',
        'status' => 'aktif',
        'tenggat' => '2026-12-30',
    ]);

    $transaksi = TransaksiDonasi::create([
        'wishlist_donasi_id' => $wishlist->id,
        'order_id' => 'ALR-DON-20261223-WL0001',
        'nama' => 'Siti Aminah',
        'nominal' => 100000,
        'anonim' => false,
        'status_pembayaran' => 'pending',
    ]);

    $this->postJson(route('midtrans.webhook'), [
        'order_id' => $transaksi->order_id,
        'status_code' => '200',
        'gross_amount' => '100000.00',
        'transaction_status' => 'settlement',
        'payment_type' => 'qris',
        'settlement_time' => '2026-12-23 12:05:00',
        'signature_key' => buatSignatureMidtrans($transaksi->order_id, '200', '100000.00'),
    ])->assertOk();

    expect($transaksi->fresh()->status_pembayaran)->toBe('berhasil')
        ->and($transaksi->fresh()->metode_pembayaran)->toBe('qris')
        ->and($wishlist->fresh()->dana_terkumpul)->toBe(100000)
        ->and($wishlist->fresh()->status)->toBe('terpenuhi');

    $alokasi = AlokasiDonasi::where('transaksi_donasi_id', $transaksi->id)->first();
    expect($alokasi)->not->toBeNull()
        ->and($alokasi->otomatis)->toBeTrue()
        ->and($alokasi->nominal)->toBe(100000);

    // Donasi anonim berhasil juga tampil sebagai Anonim tanpa info kontak
    $anonim = TransaksiDonasi::create([
        'wishlist_donasi_id' => null,
        'order_id' => 'ALR-DON-20261223-ANON01',
        'nama' => null,
        'nominal' => 50000,
        'anonim' => true,
        'status_pembayaran' => 'pending',
    ]);

    $this->postJson(route('midtrans.webhook'), [
        'order_id' => $anonim->order_id,
        'status_code' => '200',
        'gross_amount' => '50000.00',
        'transaction_status' => 'settlement',
        'payment_type' => 'bca_va',
        'signature_key' => buatSignatureMidtrans($anonim->order_id, '200', '50000.00'),
    ])->assertOk();

    $this->get(route('donasi'))
        ->assertOk()
        ->assertSee('Siti Aminah')
        ->assertSee('100.000')
        ->assertSee('Anonim')
        ->assertSee('50.000');
});

test('pbi-021 tim startup alir mengalokasikan donasi umum ke wishlist dan menolak total alokasi melebihi nominal', function () {
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
    $komunitas = KomunitasRelawan::firstOrFail();

    $wishlist = $komunitas->wishlistDonasi()->create([
        'nama_barang' => 'Selimut Hangat',
        'urgensi' => 'mendesak',
        'harga_satuan' => 100000,
        'target_jumlah' => 5,
        'satuan' => 'pcs',
        'kategori' => 'sandang',
        'status' => 'aktif',
        'tenggat' => '2026-12-30',
    ]);

    $donasiUmum = TransaksiDonasi::create([
        'wishlist_donasi_id' => null,
        'order_id' => 'ALR-DON-20261223-UMUM01',
        'nama' => 'PT Peduli Banjir',
        'nominal' => 200000,
        'anonim' => false,
        'status_pembayaran' => 'berhasil',
        'waktu_bayar' => now(),
    ]);

    // Alokasi pertama: Rp 150.000 (berhasil)
    $this->actingAs($admin)
        ->post(route('admin.donasi.alokasi', $donasiUmum), [
            'wishlist_donasi_id' => $wishlist->id,
            'nominal' => 150000,
            'catatan' => 'Alokasi tahap pertama',
        ])
        ->assertRedirect(route('admin.donasi.index'))
        ->assertSessionHas('success');

    expect($donasiUmum->fresh()->totalTeralokasi())->toBe(150000)
        ->and($donasiUmum->fresh()->sisaBelumDialokasikan())->toBe(50000)
        ->and($wishlist->fresh()->dana_terkumpul)->toBe(150000);

    // Alokasi kedua: Rp 100.000 > sisa Rp 50.000 (ditolak!)
    $this->actingAs($admin)
        ->from(route('admin.donasi.index'))
        ->post(route('admin.donasi.alokasi', $donasiUmum), [
            'wishlist_donasi_id' => $wishlist->id,
            'nominal' => 100000,
        ])
        ->assertSessionHas('error');

    expect($donasiUmum->fresh()->totalTeralokasi())->toBe(150000)
        ->and($wishlist->fresh()->dana_terkumpul)->toBe(150000);

    // Alokasi kedua sesuai sisa: Rp 50.000 (berhasil)
    $this->actingAs($admin)
        ->post(route('admin.donasi.alokasi', $donasiUmum), [
            'wishlist_donasi_id' => $wishlist->id,
            'nominal' => 50000,
        ])
        ->assertRedirect(route('admin.donasi.index'))
        ->assertSessionHas('success');

    expect($donasiUmum->fresh()->totalTeralokasi())->toBe(200000)
        ->and($donasiUmum->fresh()->sisaBelumDialokasikan())->toBe(0)
        ->and($wishlist->fresh()->dana_terkumpul)->toBe(200000);

    expect(AuditLog::where('aksi', 'donasi.alokasi')->count())->toBe(2);
});

test('pbi-021 halaman admin donasi hanya dapat diakses oleh admin', function () {
    $komunitas = KomunitasRelawan::firstOrFail();
    $komunitas->user->update(['wajib_ganti_sandi' => false]);

    $this->actingAs($komunitas->user)
        ->get(route('admin.donasi.index'))
        ->assertForbidden();
});

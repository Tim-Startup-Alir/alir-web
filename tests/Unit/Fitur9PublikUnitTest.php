<?php

use App\Models\Cuaca;
use App\Models\DistribusiBantuan;
use App\Models\KomunitasRelawan;
use App\Models\LaporanBanjir;
use App\Models\RealisasiPembelian;
use App\Models\TransaksiDonasi;
use App\Models\Wilayah;
use App\Models\WishlistDonasi;
use App\Services\BmkgCuacaService;
use App\Services\PetaPublikService;
use App\Services\TransparansiService;
use Database\Seeders\KomunitasDefaultSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(Tests\TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->seed([WilayahSeeder::class, UserSeeder::class, KomunitasDefaultSeeder::class]);
    Cache::flush();
});

test('BmkgCuacaService memparsing data BMKG per 3 jam dan fallback ke database saat API gagal', function () {
    config(['alir.cuaca.driver' => 'bmkg']);
    $tirto = Wilayah::where('nama_kelurahan', 'Tirto')->firstOrFail();

    $waktu1 = now('Asia/Jakarta')->addHours(1)->format('Y-m-d H:00:00');
    $waktu2 = now('Asia/Jakarta')->addHours(4)->format('Y-m-d H:00:00');

    Http::fake([
        'api.bmkg.go.id/*' => Http::sequence()
            ->push([
                'lokasi' => ['adm4' => $tirto->kode_adm4],
                'data' => [
                    [
                        'cuaca' => [
                            [
                                ['local_datetime' => $waktu1, 't' => 28, 'hu' => 84, 'weather_desc' => 'Hujan Ringan', 'tp' => 2.5, 'ws' => 11.2],
                                ['local_datetime' => $waktu2, 't' => 26, 'hu' => 90, 'weather_desc' => 'Berawan', 'tp' => 0.2, 'ws' => 9.0],
                            ],
                        ],
                    ],
                ],
            ], 200)
            ->push(['message' => 'error'], 500),
    ]);

    $service = app(BmkgCuacaService::class);
    $hasil = $service->untukWilayah($tirto, true);

    expect($hasil['tersedia'])->toBeTrue();
    expect($hasil['cadangan'])->toBeFalse();
    expect($hasil['terkini']['suhu_c'])->toBe(28);
    expect($hasil['terkini']['kondisi'])->toBe('Hujan Ringan');
    expect(count($hasil['prakiraan_3jam']))->toBe(2);
    expect(Cuaca::where('wilayah_id', $tirto->id)->count())->toBe(2);

    // Simulasikan API BMKG gagal & cache kosong -> harus fallback ke data database dengan penanda cadangan
    Cache::flush();

    $cadangan = $service->untukWilayah($tirto);
    expect($cadangan['tersedia'])->toBeTrue();
    expect($cadangan['cadangan'])->toBeTrue();
    expect($cadangan['terkini']['kondisi'])->toBe('Hujan Ringan');
});

test('PetaPublikService membulatkan koordinat, menyaring status valid, dan tidak membocorkan data pribadi', function () {
    $tirto = Wilayah::where('nama_kelurahan', 'Tirto')->firstOrFail();

    $induk = LaporanBanjir::create([
        'wilayah_id' => $tirto->id,
        'kode_pelacakan' => 'ALR-PRIV01',
        'nama_pelapor' => 'Pelapor Rahasia',
        'alamat_singkat' => 'Jl. Rahasia No. 1',
        'latitude' => -6.8928127,
        'longitude' => 109.6515389,
        'severity' => 'berat',
        'jumlah_warga' => 25,
        'status' => 'terverifikasi',
        'nomor_wa_pelapor' => '081234567890',
        'diverifikasi_pada' => now(),
    ]);

    // Laporan menunggu, ditolak, dan digabung tidak boleh tampil
    LaporanBanjir::create([
        'wilayah_id' => $tirto->id,
        'kode_pelacakan' => 'ALR-WAIT01',
        'alamat_singkat' => 'Menunggu',
        'latitude' => -6.892,
        'longitude' => 109.651,
        'severity' => 'ringan',
        'jumlah_warga' => 3,
        'status' => 'menunggu_verifikasi',
        'nomor_wa_pelapor' => '081234567891',
    ]);
    LaporanBanjir::create([
        'laporan_banjir_induk_id' => $induk->id,
        'wilayah_id' => $tirto->id,
        'kode_pelacakan' => 'ALR-DUP001',
        'alamat_singkat' => 'Duplikat',
        'latitude' => -6.892,
        'longitude' => 109.651,
        'severity' => 'ringan',
        'jumlah_warga' => 2,
        'status' => 'digabung',
        'nomor_wa_pelapor' => '081234567892',
    ]);

    $hasil = app(PetaPublikService::class)->titikBanjir();

    expect($hasil['data'])->toHaveCount(1);
    $item = $hasil['data'][0];

    expect($item['latitude'])->toBe(-6.893);
    expect($item['longitude'])->toBe(109.652);
    expect($item)->not->toHaveKeys(['id', 'kode_pelacakan', 'nama_pelapor', 'nomor_wa_pelapor', 'alamat_singkat', 'catatan']);
});

test('TransparansiService hanya menghitung donasi berhasil dan menyembunyikan nama anonim', function () {
    $kom = KomunitasRelawan::firstOrFail();

    $wl = WishlistDonasi::create([
        'komunitas_relawan_id' => $kom->id,
        'nama_barang' => 'Beras 5 kg',
        'urgensi' => 'kritis',
        'harga_satuan' => 65000,
        'target_jumlah' => 20,
        'satuan' => 'paket',
        'kategori' => 'pangan',
        'status' => 'aktif',
    ]);

    TransaksiDonasi::create([
        'wishlist_donasi_id' => $wl->id,
        'order_id' => 'ORD-OK-1',
        'nama' => 'Budi Santoso',
        'nominal' => 500000,
        'anonim' => true,
        'status_pembayaran' => 'berhasil',
        'waktu_bayar' => now(),
    ]);
    TransaksiDonasi::create([
        'wishlist_donasi_id' => $wl->id,
        'order_id' => 'ORD-PEND-1',
        'nama' => 'Pending User',
        'nominal' => 900000,
        'anonim' => false,
        'status_pembayaran' => 'pending',
    ]);

    $beli = RealisasiPembelian::create([
        'wishlist_donasi_id' => $wl->id,
        'nama_barang' => 'Beras 5 kg',
        'jumlah' => 5,
        'harga_satuan' => 65000,
        'vendor' => 'Toko Beras',
        'nomor_invoice' => 'INV-01',
        'tanggal' => now()->toDateString(),
    ]);

    DistribusiBantuan::create([
        'komunitas_relawan_id' => $kom->id,
        'posko_id' => $kom->poskoUtama()->id,
        'realisasi_pembelian_id' => $beli->id,
        'item' => 'Beras 5 kg',
        'jumlah' => 5,
        'tanggal' => now()->toDateString(),
    ]);

    $service = app(TransparansiService::class);
    $ringkasan = $service->ringkasan();

    expect($ringkasan['dana_masuk'])->toBe(500000);
    expect($ringkasan['dana_dibelanjakan'])->toBe(325000);
    expect($ringkasan['saldo_siap_belanja'])->toBe(175000);
    expect($ringkasan['total_barang_tersalur'])->toBe(5);

    $trace = $service->telusuriWishlist($wl);
    expect($trace['donasi'][0]['nama'])->toBe('Anonim');
});

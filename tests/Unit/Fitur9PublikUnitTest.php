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
use App\Services\BmkgMaritimService;
use App\Services\PetaPublikService;
use App\Services\TransparansiService;
use Carbon\Carbon;
use Database\Seeders\KomunitasDefaultSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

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

    $sekarangWib = now('Asia/Jakarta');
    expect($hasil['tersedia'])->toBeTrue();
    expect($hasil['cadangan'])->toBeFalse();
    expect($hasil['diperbarui_label'])->toContain($sekarangWib->format('H.').substr($sekarangWib->format('i'), 0, 1));
    expect($hasil['diambil_pada'])->toEndWith('+07:00');
    expect($hasil['terkini']['suhu_c'])->toBe(28);
    expect($hasil['terkini']['kondisi'])->toBe('Hujan Ringan');
    expect(count($hasil['prakiraan_3jam']))->toBe(2);
    expect(Cuaca::where('wilayah_id', $tirto->id)->count())->toBe(2);

    // Simulasikan API BMKG gagal & cache kosong -> harus fallback ke data database dengan penanda cadangan
    Cache::flush();

    $cadangan = $service->untukWilayah($tirto);
    expect($cadangan['tersedia'])->toBeTrue();
    expect($cadangan['cadangan'])->toBeTrue();
    expect($cadangan['diperbarui_label'])->toBe($hasil['diperbarui_label']);
    expect($cadangan['terkini']['jam_label'])->toBe($hasil['terkini']['jam_label']);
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

test('BmkgMaritimService memparsing XK018 UTC ke WIB, peringatan rob Pekalongan/Jateng, dan fallback ke cadangan saat API gagal', function () {
    $this->travelTo(Carbon::parse('2026-12-03 08:00:00', 'Asia/Jakarta'));
    config(['alir.cuaca.driver' => 'bmkg']);

    Http::fake([
        'dataweb.bmkg.go.id/maritim/fisp/multi-api/pelabuhan/*' => Http::sequence()
            ->push([
                'code' => 'XK018',
                'name' => ['id' => 'Pelabuhan Perikanan Nusantara'],
                'issued' => '2026-12-01 12:00 UTC',
                'forecast_day1' => [
                    [
                        'time' => '2026-12-02 00:00 UTC', // 07.00 WIB
                        'weather' => 'Cerah Berawan',
                        'temp_avg' => 27,
                        'rh_avg' => 88,
                        'wind_from' => 'Barat Daya',
                        'wind_speed' => 4,
                        'wind_gust' => 8,
                        'wave_cat' => 'Rendah',
                        'wave_height' => 0.5,
                        'current_to' => 'Timur Laut',
                        'current_speed' => 0.62,
                        'tides' => 0.05,
                    ],
                    [
                        'time' => '2026-12-02 06:00 UTC', // 13.00 WIB
                        'weather' => 'Berawan',
                        'temp_avg' => 30,
                        'rh_avg' => 79,
                        'wind_from' => 'Barat Laut',
                        'wind_speed' => 7,
                        'wind_gust' => 14,
                        'wave_cat' => 'Rendah',
                        'wave_height' => 0.7,
                        'current_to' => 'Timur',
                        'current_speed' => 0.85,
                        'tides' => 0.42,
                    ],
                ],
                'forecast_day2-4' => [
                    [
                        'time' => '2026-12-03 06:00 UTC',
                        'weather' => 'Hujan Ringan',
                        'temp_avg' => 28,
                        'rh_avg' => 85,
                        'wave_cat' => 'Rendah',
                        'wave_height' => 0.6,
                        'current_to' => 'Timur',
                        'current_speed' => 0.50,
                        'tides' => 0.35,
                    ],
                    [
                        'time' => '2026-12-04 06:00 UTC',
                        'weather' => 'Berawan',
                        'temp_avg' => 29,
                        'rh_avg' => 82,
                        'wave_cat' => 'Rendah',
                        'wave_height' => 0.5,
                        'current_to' => 'Timur Laut',
                        'current_speed' => 0.45,
                        'tides' => 0.31,
                    ],
                ],
            ], 200)
            ->push(null, 500),
        'dataweb.bmkg.go.id/maritim/fisp/api/warning/banjirrob/*' => Http::sequence()
            ->push([
                'title' => ['id' => 'Peringatan Dini Banjir Pesisir (Rob) Provinsi'],
                'condition' => ['id' => 'Pasang maksimum berpotensi menimbulkan banjir pesisir.'],
                'validity' => ['start' => '2026-12-03', 'end' => '2026-12-05'],
                'daily_forecasts' => [
                    [
                        'date' => '2026-12-03',
                        'areas' => [
                            '332612' => [
                                'idkecamatan' => '332612',
                                'kecamatan' => 'Wonokerto',
                                'kabkota' => 'Pekalongan',
                                'provinsi' => 'Jawa Tengah',
                            ],
                            '332713' => [
                                'idkecamatan' => '332713',
                                'kecamatan' => 'Ulujami',
                                'kabkota' => 'Pemalang',
                                'provinsi' => 'Jawa Tengah',
                            ],
                        ],
                    ],
                ],
            ], 200)
            ->push(null, 500),
    ]);

    $service = app(BmkgMaritimService::class);
    $live = $service->ringkasan();

    expect($live['tersedia'])->toBeTrue();
    expect($live['cadangan'])->toBeFalse();
    expect($live['kode'])->toBe('XK018');
    expect($live['nama'])->toBe('Pelabuhan Perikanan Nusantara Pekalongan');
    expect($live['diterbitkan_wib'])->toBe('1 Des 19.00 WIB');
    // Slot per jam tanggal 2 sudah berakhir; kalender tanggal 3–4 tetap berlaku.
    expect($live['pasang_tertinggi_m'])->toBeNull();
    expect($live['per_jam_24'])->toBeEmpty();
    expect($live['harian'])->toHaveCount(2);
    expect($live['harian'][0]['rob_status'])->toBe('pekalongan');
    expect($live['peringatan_rob']['pekalongan_terdampak'])->toBeTrue();
    expect($live['peringatan_rob']['jateng_terdampak'])->toBeTrue();
    expect($live['peringatan_rob']['daftar_pekalongan'][0]['label'])->toContain('Wonokerto');
    expect($live['kalender_bulan']['jumlah_hari'])->toBeGreaterThanOrEqual(28);
    expect($live['kalender_bulan']['hari'])->toHaveCount($live['kalender_bulan']['jumlah_hari']);

    // Simulasi cache jangka pendek kedaluwarsa & API error -> fallback ke cadangan permanen (NFR-08)
    Cache::forget(BmkgMaritimService::CACHE_KEY);
    $fallback = $service->ringkasan();

    expect($fallback['tersedia'])->toBeTrue();
    expect($fallback['cadangan'])->toBeTrue();
    expect($fallback['ok'])->toBeFalse();
    expect($fallback['pasang_tertinggi_m'])->toBeNull();
    expect($fallback['harian'][0]['tanggal'])->toBe('2026-12-03');
});

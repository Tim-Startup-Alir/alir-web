<?php

use App\Models\DistribusiBantuan;
use App\Models\KomunitasRelawan;
use App\Models\LaporanBanjir;
use App\Models\RealisasiPembelian;
use App\Models\TransaksiDonasi;
use App\Models\Wilayah;
use App\Models\WishlistDonasi;
use Database\Seeders\KomunitasDefaultSeeder;
use Database\Seeders\NomorDaruratSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

uses(DatabaseTruncation::class);

beforeEach(function () {
    $this->seed([WilayahSeeder::class, UserSeeder::class, KomunitasDefaultSeeder::class, NomorDaruratSeeder::class]);
    KomunitasRelawan::query()->with('user')->get()->each(fn ($k) => $k->user?->update(['wajib_ganti_sandi' => false]));
});

test('pbi-9.1 dan pbi-9.3 dusk halaman landing, peta publik, transparansi, dan cuaca tampil serta filter berjalan', function () {
    $tirto = Wilayah::where('nama_kelurahan', 'Tirto')->firstOrFail();
    $kom = KomunitasRelawan::where('nama', 'Komunitas Relawan Tirto')->firstOrFail();

    LaporanBanjir::create([
        'wilayah_id' => $tirto->id,
        'kode_pelacakan' => 'ALR-DSK901',
        'alamat_singkat' => 'Lokasi Uji Dusk',
        'latitude' => (float) $tirto->latitude,
        'longitude' => (float) $tirto->longitude,
        'severity' => 'berat',
        'jumlah_warga' => 18,
        'status' => 'terverifikasi',
        'nomor_wa_pelapor' => '081299990000',
        'diverifikasi_pada' => now(),
    ]);

    $wl = WishlistDonasi::create([
        'komunitas_relawan_id' => $kom->id,
        'nama_barang' => 'Paket Sembako Dusk',
        'urgensi' => 'kritis',
        'harga_satuan' => 100000,
        'target_jumlah' => 10,
        'satuan' => 'paket',
        'kategori' => 'pangan',
        'status' => 'aktif',
    ]);

    TransaksiDonasi::create([
        'wishlist_donasi_id' => $wl->id,
        'order_id' => 'ORD-DSK-1',
        'nama' => 'Donatur Tersembunyi',
        'nominal' => 300000,
        'anonim' => true,
        'status_pembayaran' => 'berhasil',
        'waktu_bayar' => now(),
    ]);

    $beli = RealisasiPembelian::create([
        'wishlist_donasi_id' => $wl->id,
        'nama_barang' => 'Paket Sembako Dusk',
        'jumlah' => 3,
        'harga_satuan' => 100000,
        'vendor' => 'UD Dusk',
        'nomor_invoice' => 'INV-DSK-1',
        'tanggal' => now()->toDateString(),
    ]);

    DistribusiBantuan::create([
        'komunitas_relawan_id' => $kom->id,
        'posko_id' => $kom->poskoUtama()->id,
        'realisasi_pembelian_id' => $beli->id,
        'item' => 'Paket Sembako Dusk',
        'jumlah' => 3,
        'tanggal' => now()->toDateString(),
    ]);

    /** @var DuskTestCase $dusk */
    $dusk = $this;
    $dusk->browse(function (Browser $browser) use ($tirto) {
        $browser->visit('/')
            ->waitForText('Air naik.')
            ->waitFor('#map.leaflet-container', 15)
            ->waitForText('Kel. Tirto', 10)
            ->select('@peta-filter-wilayah', (string) $tirto->id)
            ->click('@peta-tab-terverifikasi')
            ->waitForText('Kel. Tirto', 5)
            ->scrollIntoView('#wishlist')
            ->waitForText('Paket Sembako Dusk', 5)
            ->scrollIntoView('#kontak')
            ->waitForText('112', 5);

        $browser->visit('/transparansi')
            ->waitForText('Donasi Masuk (Berhasil)')
            ->assertSee('Paket Sembako Dusk')
            ->assertSee('Anonim')
            ->assertDontSee('Donatur Tersembunyi')
            ->assertSee('UD Dusk');

        $sekarangWib = now('Asia/Jakarta');
        $tglTersediaBesok = $sekarangWib->day < $sekarangWib->daysInMonth ? '@rob-tgl-' . ($sekarangWib->day + 1) : '.cd.has-data';
        $tglLuarHorizon = $sekarangWib->day <= 20 ? '@rob-tgl-28' : '@rob-tgl-1';

        $browser->visit('/cuaca')
            ->waitForText('Prakiraan per 3 jam')
            ->waitForText('Pelabuhan Perikanan Nusantara Pekalongan', 5)
            ->assertSee('0,36 m')
            ->scrollIntoView('#pasang')
            ->waitForText('BMKG Maritim', 5)
            ->waitFor('svg#tide path', 5)
            ->assertPresent('#tslide')
            ->scrollIntoView('#kalender-4hari')
            ->waitFor('@rob-tgl-1', 5)
            ->assertPresent('@rob-tgl-28')
            ->click($tglTersediaBesok)
            ->waitForTextIn('@rob-day-pick', '0,34 m', 5)
            ->assertSeeIn('@rob-day-pick', 'Ulujami (Pemalang)')
            ->click($tglLuarHorizon)
            ->waitForTextIn('@rob-day-pick', 'Data belum tersedia', 5)
            ->assertSeeIn('@rob-day-pick', 'Di luar jangkauan prakiraan 4 hari BMKG Maritim');
    });
});

test('pbi-9.2 dusk komunitas mengelola posko dan izin tampil publik', function () {
    $tirtoKom = KomunitasRelawan::where('nama', 'Komunitas Relawan Tirto')->firstOrFail();
    $tirtoWil = Wilayah::where('nama_kelurahan', 'Tirto')->firstOrFail();

    /** @var DuskTestCase $dusk */
    $dusk = $this;
    $dusk->browse(function (Browser $browser) use ($tirtoKom, $tirtoWil) {
        $browser->visit('/login')
            ->type('email', $tirtoKom->user->email)
            ->type('password', 'password')
            ->click('@login-submit')
            ->waitForLocation('/komunitas')
            ->click('@menu-komunitas-posko')
            ->waitForLocation('/komunitas/posko')
            ->assertSee('Posko & Area Layanan')
            ->click('@toggle-izin-publik')
            ->waitForText('disembunyikan dari peta publik', 10)
            ->click('@tambah-posko')
            ->waitForLocation('/komunitas/posko/create')
            ->type('nama', 'Posko Dusk Tirto 2')
            ->clear('radius_m')
            ->type('radius_m', '1400')
            ->clear('latitude')
            ->type('latitude', (string) $tirtoWil->latitude)
            ->clear('longitude')
            ->type('longitude', (string) $tirtoWil->longitude)
            ->click('@submit-posko')
            ->waitForLocation('/komunitas/posko')
            ->waitForText('Posko Dusk Tirto 2', 10);
    });
});

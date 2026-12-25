<?php

use App\Models\AuditLog;
use App\Models\DistribusiBantuan;
use App\Models\KomunitasRelawan;
use App\Models\LaporanBanjir;
use App\Models\Posko;
use App\Models\RealisasiPembelian;
use App\Models\TransaksiDonasi;
use App\Models\User;
use App\Models\Wilayah;
use App\Models\WishlistDonasi;
use Database\Seeders\KomunitasDefaultSeeder;
use Database\Seeders\NomorDaruratSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([WilayahSeeder::class, UserSeeder::class, KomunitasDefaultSeeder::class, NomorDaruratSeeder::class]);
    Cache::flush();
    KomunitasRelawan::query()->with('user')->get()->each(fn ($k) => $k->user?->update(['wajib_ganti_sandi' => false]));
    config(['alir.cuaca.driver' => 'fake']);
});

test('pbi-9.1 peta publik hanya mengembalikan titik terverifikasi dengan filter wilayah/status dan tanpa data pribadi', function () {
    $tirto = Wilayah::where('nama_kelurahan', 'Tirto')->firstOrFail();
    $degayu = Wilayah::where('nama_kelurahan', 'Degayu')->firstOrFail();

    LaporanBanjir::create([
        'wilayah_id' => $tirto->id,
        'kode_pelacakan' => 'ALR-PUB901',
        'nama_pelapor' => 'Warga Rahasia',
        'alamat_singkat' => 'Gang Mawar 10',
        'latitude' => -6.8928127,
        'longitude' => 109.6515389,
        'severity' => 'sedang',
        'jumlah_warga' => 12,
        'status' => 'terverifikasi',
        'nomor_wa_pelapor' => '081200001111',
        'diverifikasi_pada' => now(),
    ]);

    LaporanBanjir::create([
        'wilayah_id' => $degayu->id,
        'kode_pelacakan' => 'ALR-PUB902',
        'alamat_singkat' => 'Jalan Pesisir',
        'latitude' => -6.8770370,
        'longitude' => 109.7031140,
        'severity' => 'berat',
        'jumlah_warga' => 30,
        'status' => 'selesai',
        'nomor_wa_pelapor' => '081200002222',
        'diverifikasi_pada' => now()->subHour(),
    ]);

    LaporanBanjir::create([
        'wilayah_id' => $tirto->id,
        'kode_pelacakan' => 'ALR-REJ903',
        'alamat_singkat' => 'Ditolak',
        'latitude' => -6.892,
        'longitude' => 109.652,
        'severity' => 'ringan',
        'jumlah_warga' => 2,
        'status' => 'ditolak',
        'nomor_wa_pelapor' => '081200003333',
    ]);

    $res = $this->getJson(route('publik.peta.laporan', ['wilayah_id' => $tirto->id]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.kelurahan', 'Tirto')
        ->assertJsonPath('data.0.latitude', -6.893)
        ->assertJsonPath('data.0.longitude', 109.652);

    $body = $res->getContent();
    expect($body)->not->toContain('081200001111');
    expect($body)->not->toContain('ALR-PUB901');
    expect($body)->not->toContain('Warga Rahasia');
    expect($body)->not->toContain('Gang Mawar 10');

    // Filter status selesai
    $this->getJson(route('publik.peta.laporan', ['status' => 'selesai']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.kelurahan', 'Degayu');
});

test('pbi-9.2 posko publik hanya tampil jika komunitas memberi izin, dan portal komunitas membatasi kepemilikan serta radius', function () {
    $tirtoKom = KomunitasRelawan::where('nama', 'Komunitas Relawan Tirto')->firstOrFail();
    $degayuKom = KomunitasRelawan::where('nama', 'Komunitas Relawan Degayu')->firstOrFail();

    // Default seeder: izin_tampil_publik = true -> semua 3 posko tampil
    $this->getJson(route('publik.peta.posko'))
        ->assertOk()
        ->assertJsonCount(3, 'data');

    // Komunitas mencabut izin tampil publik -> posko hilang dari endpoint publik
    $this->actingAs($tirtoKom->user)
        ->patch(route('komunitas.posko.izin-publik'), ['izin_tampil_publik' => '0'])
        ->assertRedirect(route('komunitas.posko.index'));

    expect($tirtoKom->fresh()->izin_tampil_publik)->toBeFalse();
    expect(AuditLog::where('aksi', 'komunitas.izin_publik')->where('subjek_id', $tirtoKom->id)->exists())->toBeTrue();

    $this->getJson(route('publik.peta.posko'))
        ->assertOk()
        ->assertJsonCount(2, 'data');

    // Radius di luar 100..10000 ditolak, luar cakupan tanpa pernyataan ditolak
    $this->actingAs($tirtoKom->user)
        ->post(route('komunitas.posko.store'), [
            'nama' => 'Posko Cabang',
            'latitude' => -7.3000000,
            'longitude' => 109.9000000,
            'radius_m' => 15000,
        ])
        ->assertSessionHasErrors(['radius_m', 'pernyataan_luar_cakupan']);

    // Tambah posko sah milik Tirto
    $tirtoWil = Wilayah::where('nama_kelurahan', 'Tirto')->firstOrFail();
    $this->actingAs($tirtoKom->user)
        ->post(route('komunitas.posko.store'), [
            'nama' => 'Posko Cabang Tirto',
            'alamat' => 'Jl. Tirto Raya',
            'latitude' => $tirtoWil->latitude,
            'longitude' => $tirtoWil->longitude,
            'radius_m' => 1200,
        ])
        ->assertRedirect(route('komunitas.posko.index'));

    $poskoCabang = Posko::where('nama', 'Posko Cabang Tirto')->firstOrFail();

    // Komunitas lain (Degayu) tidak boleh mengakses/mengubah/menghapus posko milik Tirto
    $this->actingAs($degayuKom->user)->get(route('komunitas.posko.edit', $poskoCabang))->assertForbidden();
    $this->actingAs($degayuKom->user)->delete(route('komunitas.posko.destroy', $poskoCabang))->assertForbidden();

    // Jika posko masih dirujuk distribusi_bantuan, hapus menampilkan pesan ramah (tidak error 500)
    DistribusiBantuan::create([
        'komunitas_relawan_id' => $tirtoKom->id,
        'posko_id' => $poskoCabang->id,
        'item' => 'Air Mineral',
        'jumlah' => 10,
        'tanggal' => now()->toDateString(),
    ]);

    $this->actingAs($tirtoKom->user)
        ->delete(route('komunitas.posko.destroy', $poskoCabang))
        ->assertRedirect(route('komunitas.posko.index'))
        ->assertSessionHas('error');

    expect(Posko::find($poskoCabang->id))->not->toBeNull();
});

test('pbi-9.3 landing page, dashboard transparansi, dan cuaca BMKG berjalan dengan data nyata serta empty state aman', function () {
    $this->get(route('landing'))
        ->assertOk()
        ->assertSee('Air naik.')
        ->assertSee('Titik banjir')
        ->assertSee('112')
        ->assertSee('0,36 m');

    $this->get(route('cuaca'))
        ->assertOk()
        ->assertSee('BMKG Maritim')
        ->assertSee('Pelabuhan Perikanan Nusantara Pekalongan')
        ->assertSee('0,36 m')
        ->assertSee('Pasang Surut &amp; Peringatan Dini Rob', false);

    // Isi data transparansi dan verifikasi penelusuran wishlist
    $kom = KomunitasRelawan::firstOrFail();
    $wl = WishlistDonasi::create([
        'komunitas_relawan_id' => $kom->id,
        'nama_barang' => 'Selimut Tebal',
        'urgensi' => 'mendesak',
        'harga_satuan' => 80000,
        'target_jumlah' => 10,
        'satuan' => 'pcs',
        'kategori' => 'sandang',
        'status' => 'aktif',
    ]);
    TransaksiDonasi::create([
        'wishlist_donasi_id' => $wl->id,
        'order_id' => 'ORD-TR-1',
        'nama' => 'Rahasia Anonim',
        'nominal' => 240000,
        'anonim' => true,
        'status_pembayaran' => 'berhasil',
        'waktu_bayar' => now(),
    ]);
    $beli = RealisasiPembelian::create([
        'wishlist_donasi_id' => $wl->id,
        'nama_barang' => 'Selimut Tebal',
        'jumlah' => 3,
        'harga_satuan' => 80000,
        'vendor' => 'Toko Jaya',
        'nomor_invoice' => 'INV-99',
        'tanggal' => now()->toDateString(),
    ]);
    DistribusiBantuan::create([
        'komunitas_relawan_id' => $kom->id,
        'posko_id' => $kom->poskoUtama()->id,
        'realisasi_pembelian_id' => $beli->id,
        'item' => 'Selimut Tebal',
        'jumlah' => 3,
        'tanggal' => now()->toDateString(),
    ]);

    Cache::flush();

    $this->get(route('transparansi', ['wishlist' => $wl->id]))
        ->assertOk()
        ->assertSee('Selimut Tebal')
        ->assertSee('Anonim')
        ->assertDontSee('Rahasia Anonim')
        ->assertSee('Toko Jaya');
});

test('command alir:perbarui-cuaca menangani kegagalan API BMKG tanpa crash', function () {
    config(['alir.cuaca.driver' => 'bmkg']);
    Http::fake(['*' => Http::response(null, 503)]);

    $this->artisan('alir:perbarui-cuaca')->assertExitCode(0);

    $this->get(route('cuaca'))
        ->assertOk()
        ->assertSee('Data belum tersedia');
});

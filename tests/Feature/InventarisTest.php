<?php

use App\Models\Inventaris;
use App\Models\KomunitasRelawan;
use App\Models\MutasiStok;
use App\Models\User;
use Database\Seeders\KomunitasDefaultSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([WilayahSeeder::class, UserSeeder::class, KomunitasDefaultSeeder::class]);
    $this->user = User::where('email', 'komunitas.tirto@alir.test')->firstOrFail();
    $this->user->update(['wajib_ganti_sandi' => false]);
    $this->komunitas = $this->user->komunitasRelawan;
    $this->actingAs($this->user);
});

function dataInventaris(array $overrides = []): array
{
    return array_merge([
        'nama_barang' => 'Paket makanan',
        'kategori' => 'pangan',
        'satuan' => 'paket',
        'stok_minimum' => 5,
    ], $overrides);
}

function catatMutasi(int $jumlah, string $keterangan = 'Donasi komunitas', ?string $key = null): array
{
    return [
        'keterangan' => $keterangan,
        'jumlah' => $jumlah,
        'tanggal' => now()->toDateString(),
        'idempotency_key' => $key ?? (string) Str::uuid(),
    ];
}

test('community can create and update its inventory item', function () {
    $this->post(route('komunitas.inventaris.store'), dataInventaris())
        ->assertRedirect();

    $item = Inventaris::where('komunitas_relawan_id', $this->komunitas->id)->firstOrFail();
    expect($item->stok)->toBe(0);

    $this->put(route('komunitas.inventaris.update', $item), dataInventaris([
        'nama_barang' => 'Paket pangan',
        'stok_minimum' => 8,
    ]))->assertRedirect(route('komunitas.inventaris.show', $item));

    expect($item->fresh()->nama_barang)->toBe('Paket pangan')
        ->and($item->fresh()->stok_minimum)->toBe(8)
        ->and($item->fresh()->stok)->toBe(0);
});

test('units containing quantities need updating while text units remain unchanged', function () {
    $numericUnit = new Inventaris(['satuan' => '3']);
    $combinedUnit = new Inventaris(['satuan' => '10pcs']);
    $textUnit = new Inventaris(['satuan' => 'paket']);

    expect($numericUnit->satuan_tampilan)->toBe('Satuan perlu diperbarui')
        ->and($numericUnit->satuan)->toBe('3')
        ->and($combinedUnit->satuan_tampilan)->toBe('Satuan perlu diperbarui')
        ->and($combinedUnit->satuan)->toBe('10pcs')
        ->and($textUnit->satuan_tampilan)->toBe('paket');
});

test('inventory units must be descriptive text on create and update', function () {
    $this->post(route('komunitas.inventaris.store'), dataInventaris(['satuan' => '50']))
        ->assertSessionHasErrors('satuan');

    $item = $this->komunitas->inventaris()->create(dataInventaris());
    $this->from(route('komunitas.inventaris.show', $item))
        ->put(route('komunitas.inventaris.update', $item), dataInventaris(['satuan' => '10pcs']))
        ->assertRedirect(route('komunitas.inventaris.show', $item))
        ->assertSessionHasErrors('satuan');

    expect($item->fresh()->satuan)->toBe('paket');
});

test('inventory list, detail, edit and movement forms render for the owner', function () {
    $item = $this->komunitas->inventaris()->create(dataInventaris());

    $this->get(route('komunitas.inventaris.index'))
        ->assertOk()
        ->assertSee('Paket makanan')
        ->assertSee('0 paket', false)
        ->assertSee('Min. 5 paket', false);
    $this->get(route('komunitas.inventaris.create'))
        ->assertOk()
        ->assertSee('Tambah item inventaris')
        ->assertSee('Isi nama unit tanpa angka');
    $this->get(route('komunitas.inventaris.show', $item))->assertOk()->assertSee('Riwayat mutasi');
    $this->get(route('komunitas.inventaris.edit', $item))
        ->assertOk()
        ->assertSee('Ubah data inventaris')
        ->assertSee('value="paket"', false);
    $this->get(route('komunitas.inventaris.mutasi.form', [$item, 'masuk']))
        ->assertOk()
        ->assertSee('Sumber barang')
        ->assertSee('Jumlah (paket)')
        ->assertSee('type="number"', false);
    $this->get(route('komunitas.inventaris.mutasi.form', [$item, 'keluar']))
        ->assertOk()
        ->assertSee('Tujuan barang')
        ->assertSee('Jumlah (paket)')
        ->assertSee('type="number"', false);
});

test('inventory dashboard summarizes actual stock levels and latest movements', function () {
    $aman = $this->komunitas->inventaris()->create(dataInventaris(['nama_barang' => 'Paket aman', 'stok_minimum' => 5]));
    $menipis = $this->komunitas->inventaris()->create(dataInventaris(['nama_barang' => 'Paket menipis', 'stok_minimum' => 5]));
    $kritis = $this->komunitas->inventaris()->create(dataInventaris(['nama_barang' => 'Paket kritis', 'stok_minimum' => 5]));
    $aman->mutasiStok()->create(['jenis' => 'masuk', 'jumlah' => 6, 'keterangan' => 'Donasi warga', 'tanggal' => now()]);
    $menipis->mutasiStok()->create(['jenis' => 'masuk', 'jumlah' => 2, 'keterangan' => 'Stok bantuan', 'tanggal' => now()]);

    $this->get(route('komunitas.inventaris.index'))
        ->assertOk()
        ->assertSee('Ringkasan stok')
        ->assertSee('Perubahan stok')
        ->assertSee('Paket aman')
        ->assertSee('Paket menipis')
        ->assertSee('Paket kritis')
        ->assertSee('Donasi warga')
        ->assertSee('6 paket', false)
        ->assertSee('Min. 5 paket', false)
        ->assertSee('aria-valuenow="100"', false);
});

test('community cannot view or mutate another community inventory', function () {
    $pemilikLain = KomunitasRelawan::where('id', '!=', $this->komunitas->id)->firstOrFail();
    $item = $pemilikLain->inventaris()->create(dataInventaris(['nama_barang' => 'Tenda darurat']));

    $this->get(route('komunitas.inventaris.show', $item))->assertNotFound();
    $this->put(route('komunitas.inventaris.update', $item), dataInventaris())->assertNotFound();
    $this->post(route('komunitas.inventaris.mutasi.store', [$item, 'masuk']), catatMutasi(3))
        ->assertNotFound();

    expect($item->fresh()->stok)->toBe(0);
});

test('item with movement history cannot be deleted and displays a clear message', function () {
    $item = $this->komunitas->inventaris()->create(dataInventaris());
    $item->mutasiStok()->create([
        'jenis' => 'masuk',
        'jumlah' => 2,
        'keterangan' => 'Donasi',
        'tanggal' => now(),
    ]);

    $this->from(route('komunitas.inventaris.show', $item))
        ->delete(route('komunitas.inventaris.destroy', $item))
        ->assertRedirect(route('komunitas.inventaris.show', $item))
        ->assertSessionHas('error', 'Item tidak dapat dihapus karena sudah memiliki riwayat mutasi atau permintaan logistik.');

    expect($item->fresh())->not->toBeNull();
});

test('item without movement or request history can be deleted', function () {
    $item = $this->komunitas->inventaris()->create(dataInventaris());

    $this->delete(route('komunitas.inventaris.destroy', $item))
        ->assertRedirect(route('komunitas.inventaris.index'));

    $this->assertDatabaseMissing('inventaris', ['id' => $item->id]);
});

test('stock receipt increases stock and repeated form submission is idempotent', function () {
    $item = $this->komunitas->inventaris()->create(dataInventaris());
    $data = catatMutasi(7, 'Bantuan warga');
    $data['tanggal'] = '2026-12-19';

    $this->post(route('komunitas.inventaris.mutasi.store', [$item, 'masuk']), $data)->assertRedirect();
    $this->post(route('komunitas.inventaris.mutasi.store', [$item, 'masuk']), $data)->assertRedirect();

    expect($item->fresh()->stok)->toBe(0)
        ->and($item->mutasiStok()->count())->toBe(1)
        ->and($item->mutasiStok()->first()->keterangan)->toBe('Bantuan warga')
        ->and($item->mutasiStok()->first()->tanggal->toDateString())->toBe('2026-12-19')
        ->and($item->mutasiStok()->first()->status_konfirmasi)->toBe('menunggu');

    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $item->mutasiStok()->first()->konfirmasi($admin);
    expect($item->fresh()->stok)->toBe(7);

    $this->get(route('komunitas.inventaris.show', $item))
        ->assertOk()
        ->assertSee('Riwayat mutasi')
        ->assertSee('Bantuan warga')
        ->assertSee('>paket</dd>', false)
        ->assertSee('>7 paket</dd>', false)
        ->assertSee('>5 paket</dd>', false)
        ->assertSee('>7 paket</td>', false);
});

test('detail keeps units containing quantities separate from stock and movement amounts', function () {
    $item = $this->komunitas->inventaris()->create(dataInventaris([
        'satuan' => '10pcs',
        'stok_minimum' => 12,
    ]));
    $item->mutasiStok()->create([
        'jenis' => 'masuk',
        'jumlah' => 5,
        'keterangan' => 'Bantuan warga',
        'tanggal' => now(),
    ]);

    $this->get(route('komunitas.inventaris.show', $item))
        ->assertOk()
        ->assertSee('>Satuan perlu diperbarui</dd>', false)
        ->assertSee('>5</dd>', false)
        ->assertSee('>12</dd>', false)
        ->assertSee('>5</td>', false)
        ->assertDontSee('5 10pcs', false)
        ->assertDontSee('5 Satuan perlu diperbarui', false)
        ->assertDontSee('12 Satuan perlu diperbarui', false);

    $this->get(route('komunitas.inventaris.index'))
        ->assertOk()
        ->assertSee('Satuan perlu diperbarui')
        ->assertDontSee('5 10pcs', false)
        ->assertDontSee('Min. 12 10pcs', false);

    $this->get(route('komunitas.inventaris.edit', $item))
        ->assertOk()
        ->assertSee('Satuan lama mengandung angka')
        ->assertSee('value=""', false);

    expect($item->fresh()->satuan)->toBe('10pcs');
});

test('stock issue decreases stock and rejects amounts beyond available stock', function () {
    $item = $this->komunitas->inventaris()->create(dataInventaris());
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $this->post(route('komunitas.inventaris.mutasi.store', [$item, 'masuk']), catatMutasi(4))
        ->assertRedirect();
    $item->mutasiStok()->where('jenis', 'masuk')->firstOrFail()->konfirmasi($admin);

    $mutasiKeluar = catatMutasi(3, 'Posko warga');
    $this->post(route('komunitas.inventaris.mutasi.store', [$item, 'keluar']), $mutasiKeluar)
        ->assertRedirect();
    $this->post(route('komunitas.inventaris.mutasi.store', [$item, 'keluar']), $mutasiKeluar)
        ->assertRedirect();
    $item->mutasiStok()->where('jenis', 'keluar')->firstOrFail()->konfirmasi($admin);

    expect($item->fresh()->stok)->toBe(1)
        ->and($item->mutasiStok()->where('jenis', 'keluar')->where('status_konfirmasi', 'dikonfirmasi')->sum('jumlah'))->toBe(3)
        ->and($item->mutasiStok()->where('jenis', 'keluar')->count())->toBe(1);

    $this->post(route('komunitas.inventaris.mutasi.store', [$item, 'keluar']), catatMutasi(2))
        ->assertSessionHasErrors('jumlah');
    $this->post(route('komunitas.inventaris.mutasi.store', [$item, 'keluar']), catatMutasi(0))
        ->assertSessionHasErrors('jumlah');

    expect($item->fresh()->stok)->toBe(1)
        ->and($item->mutasiStok()->count())->toBe(2);
});

test('stock indicator follows exact minimum and zero-stock thresholds', function () {
    $item = $this->komunitas->inventaris()->create(dataInventaris(['stok_minimum' => 5]));
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $this->post(route('komunitas.inventaris.mutasi.store', [$item, 'masuk']), catatMutasi(6))
        ->assertRedirect();
    $item->mutasiStok()->where('jenis', 'masuk')->firstOrFail()->konfirmasi($admin);
    expect($item->fresh()->level_stok)->toBe('aman');

    $this->post(route('komunitas.inventaris.mutasi.store', [$item, 'keluar']), catatMutasi(1))
        ->assertRedirect();
    $item->mutasiStok()->where('jenis', 'keluar')->latest('id')->firstOrFail()->konfirmasi($admin);
    expect($item->fresh()->level_stok)->toBe('menipis');

    $this->post(route('komunitas.inventaris.mutasi.store', [$item, 'keluar']), catatMutasi(5))
        ->assertRedirect();
    $item->mutasiStok()->where('jenis', 'keluar')->latest('id')->firstOrFail()->konfirmasi($admin);
    expect($item->fresh()->level_stok)->toBe('kritis');
});

test('admin can monitor all community inventories and filter by community and status', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $pemilikLain = KomunitasRelawan::where('id', '!=', $this->komunitas->id)->firstOrFail();

    $aman = $this->komunitas->inventaris()->create(dataInventaris([
        'nama_barang' => 'Selimut cadangan',
        'stok_minimum' => 2,
    ]));
    $aman->mutasiStok()->create([
        'jenis' => 'masuk',
        'jumlah' => 8,
        'keterangan' => 'Bantuan awal',
        'tanggal' => now(),
    ]);

    $kritis = $pemilikLain->inventaris()->create(dataInventaris([
        'nama_barang' => 'Obat kritis',
        'kategori' => 'kesehatan',
        'stok_minimum' => 5,
    ]));

    $this->actingAs($admin)
        ->get(route('admin.inventaris.index'))
        ->assertOk()
        ->assertSee('Pemantauan Inventaris')
        ->assertSee('Selimut cadangan')
        ->assertSee('Obat kritis')
        ->assertSee($this->komunitas->nama)
        ->assertSee($pemilikLain->nama);

    $this->get(route('admin.inventaris.index', [
        'komunitas' => $pemilikLain->id,
        'status' => 'kritis',
    ]))
        ->assertOk()
        ->assertSee('Obat kritis')
        ->assertDontSee('Selimut cadangan');

    $this->get(route('admin.inventaris.show', $kritis))
        ->assertOk()
        ->assertSee('Obat kritis')
        ->assertSee('Riwayat mutasi')
        ->assertSee('read-only')
        ->assertDontSee('Stok Masuk')
        ->assertDontSee('Ubah Item')
        ->assertDontSee('Hapus');
});

test('admin inventory monitoring reflects community stock movements', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $item = $this->komunitas->inventaris()->create(dataInventaris([
        'nama_barang' => 'Air mineral',
        'satuan' => 'dus',
        'stok_minimum' => 3,
    ]));

    $item->mutasiStok()->create([
        'jenis' => 'masuk',
        'jumlah' => 5,
        'keterangan' => 'Bantuan warga',
        'tanggal' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('admin.inventaris.show', $item))
        ->assertOk()
        ->assertSee('5 dus')
        ->assertSee('Bantuan warga');

    $item->mutasiStok()->create([
        'jenis' => 'keluar',
        'jumlah' => 4,
        'keterangan' => 'Distribusi posko',
        'tanggal' => now(),
    ]);

    $this->get(route('admin.inventaris.show', $item))
        ->assertOk()
        ->assertSee('1 dus')
        ->assertSee('Distribusi posko')
        ->assertSee('Kritis');
});

test('manual stock movements require admin confirmation and rejection does not change stock', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $item = $this->komunitas->inventaris()->create(dataInventaris([
        'nama_barang' => 'Masker medis',
        'satuan' => 'paket',
        'stok_minimum' => 2,
    ]));

    $this->post(route('komunitas.inventaris.mutasi.store', [$item, 'masuk']), catatMutasi(5, 'Donor PMI'))
        ->assertRedirect();
    $mutasiMasuk = $item->mutasiStok()->where('jenis', 'masuk')->firstOrFail();

    expect($mutasiMasuk->status_konfirmasi)->toBe('menunggu')
        ->and($item->fresh()->stok)->toBe(0);

    $this->actingAs($admin)
        ->get(route('admin.verifikasi-mutasi.index'))
        ->assertOk()
        ->assertSee('Masker medis')
        ->assertSee('Menunggu');
    $this->get(route('admin.verifikasi-mutasi.show', $mutasiMasuk))
        ->assertOk()
        ->assertSee('Donor PMI')
        ->assertSee('Konfirmasi Mutasi');

    $this->post(route('admin.verifikasi-mutasi.konfirmasi', $mutasiMasuk))
        ->assertRedirect();
    expect($item->fresh()->stok)->toBe(5)
        ->and($mutasiMasuk->fresh()->status_konfirmasi)->toBe('dikonfirmasi')
        ->and($mutasiMasuk->fresh()->dikonfirmasi_oleh)->toBe($admin->id);

    $this->actingAs($this->user);
    $this->post(route('komunitas.inventaris.mutasi.store', [$item, 'keluar']), catatMutasi(2, 'Posko RW 5'))
        ->assertRedirect();
    $mutasiKeluar = $item->mutasiStok()->where('jenis', 'keluar')->firstOrFail();
    expect($item->fresh()->stok)->toBe(5)
        ->and($mutasiKeluar->status_konfirmasi)->toBe('menunggu');

    $this->actingAs($admin);
    $this->post(route('admin.verifikasi-mutasi.tolak', $mutasiKeluar), [
        'alasan_penolakan' => 'Jumlah bantuan belum tersedia di gudang.',
    ])->assertRedirect();

    expect($item->fresh()->stok)->toBe(5)
        ->and($mutasiKeluar->fresh()->status_konfirmasi)->toBe('ditolak')
        ->and($mutasiKeluar->fresh()->alasan_penolakan)->toBe('Jumlah bantuan belum tersedia di gudang.');

    $this->actingAs($this->user)
        ->get(route('komunitas.inventaris.show', $item))
        ->assertOk()
        ->assertSee('Ditolak')
        ->assertSee('Jumlah bantuan belum tersedia di gudang.');
});

test('inventory monitoring exposes integrated navigation tabs and mutation history', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $item = $this->komunitas->inventaris()->create(dataInventaris(['nama_barang' => 'Navigasi inventaris']));
    $mutasi = $item->mutasiStok()->create([
        'jenis' => 'masuk',
        'jumlah' => 4,
        'keterangan' => 'Bantuan navigasi',
        'tanggal' => now(),
        'status_konfirmasi' => 'menunggu',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.inventaris.index'))
        ->assertOk()
        ->assertSee('Daftar Inventaris')
        ->assertSee('Verifikasi Mutasi')
        ->assertSee('Riwayat Mutasi')
        ->assertSee('Jenis barang terdaftar')
        ->assertSee('Barang dengan stok yang perlu diperhatikan')
        ->assertSee('Barang yang membutuhkan tindak lanjut')
        ->assertDontSee('Ringkasan Inventaris')
        ->assertDontSee('Total stok menurut satuan')
        ->assertSee('Navigasi inventaris');
    $this->get(route('admin.verifikasi-mutasi.index'))
        ->assertOk()
        ->assertSee('Bantuan navigasi');
    $this->get(route('admin.verifikasi-mutasi.riwayat'))
        ->assertOk();
    $this->get(route('admin.verifikasi-mutasi.show', $mutasi))
        ->assertOk()
        ->assertSee('Pemantauan Inventaris')
        ->assertSee('Verifikasi Mutasi')
        ->assertSee('Detail Mutasi')
        ->assertSee('Bantuan navigasi')
        ->assertSee('Aksi Verifikasi')
        ->assertSee('Konfirmasi Mutasi');
});

test('community cannot confirm mutation and admin cannot submit manual mutation', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $item = $this->komunitas->inventaris()->create(dataInventaris(['nama_barang' => 'Selimut tes']));
    $this->post(route('komunitas.inventaris.mutasi.store', [$item, 'masuk']), catatMutasi(3))
        ->assertRedirect();
    $mutasi = $item->mutasiStok()->firstOrFail();

    $this->actingAs($this->user)
        ->post(route('admin.verifikasi-mutasi.konfirmasi', $mutasi))
        ->assertForbidden();
    expect($mutasi->fresh()->status_konfirmasi)->toBe('menunggu');

    $this->actingAs($admin)
        ->get(route('komunitas.inventaris.mutasi.form', [$item, 'masuk']))
        ->assertForbidden();
});

test('confirmed outgoing mutation cannot be confirmed twice and insufficient stock is rejected', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $item = $this->komunitas->inventaris()->create(dataInventaris(['nama_barang' => 'Paket tes']));
    $item->mutasiStok()->create([
        'jenis' => 'masuk',
        'jumlah' => 2,
        'keterangan' => 'Stok awal',
        'tanggal' => now(),
        'status_konfirmasi' => 'dikonfirmasi',
    ]);

    $this->post(route('komunitas.inventaris.mutasi.store', [$item, 'keluar']), catatMutasi(2, 'Posko utama'))
        ->assertRedirect();
    $mutasi = $item->mutasiStok()->where('jenis', 'keluar')->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.verifikasi-mutasi.konfirmasi', $mutasi))
        ->assertRedirect();
    expect($item->fresh()->stok)->toBe(0);

    $this->post(route('admin.verifikasi-mutasi.konfirmasi', $mutasi))
        ->assertSessionHasErrors('mutasi');
    expect($item->fresh()->stok)->toBe(0);

    $this->actingAs($this->user);
    $this->post(route('komunitas.inventaris.mutasi.store', [$item, 'keluar']), catatMutasi(1, 'Posko lain'))
        ->assertSessionHasErrors('jumlah');
    expect($item->fresh()->stok)->toBe(0);
});

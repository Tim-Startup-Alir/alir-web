<?php

use App\Models\DistribusiBantuan;
use App\Models\Inventaris;
use App\Models\KomunitasRelawan;
use App\Models\LaporanBanjir;
use App\Models\MutasiStok;
use App\Models\Penugasan;
use App\Models\PermintaanLogistik;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\DashboardOperasionalService;
use Database\Factories\LaporanBanjirFactory;
use Database\Seeders\KomunitasDefaultSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([WilayahSeeder::class, UserSeeder::class, KomunitasDefaultSeeder::class]);
    KomunitasRelawan::with('user')->get()->each(fn ($komunitas) => $komunitas->user->update(['wajib_ganti_sandi' => false]));
});

function buatLaporanDashboard(array $data = []): LaporanBanjir
{
    return LaporanBanjirFactory::new()->create($data);
}

test('dashboard hanya tersedia untuk role yang sesuai', function () {
    $this->get('/admin')->assertRedirect('/login');
    $this->get('/komunitas')->assertRedirect('/login');

    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
    $komunitas = KomunitasRelawan::firstOrFail()->user;

    $this->actingAs($komunitas)->get('/admin')->assertForbidden();
    $this->actingAs($admin)->get('/komunitas')->assertForbidden();
    $this->actingAs($admin)->get('/admin')->assertOk();
    $this->actingAs($komunitas)->get('/komunitas')->assertOk();
});

test('ringkasan menghitung semua stage penerimaan kapasitas dan keterlambatan', function () {
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
    $komunitas = KomunitasRelawan::firstOrFail();

    foreach (Penugasan::STAGE as $stage) {
        $laporan = buatLaporanDashboard(['wilayah_id' => $komunitas->wilayah_id, 'status' => 'terverifikasi']);
        $penugasan = Penugasan::create([
            'laporan_banjir_id' => $laporan->id,
            'komunitas_relawan_id' => $komunitas->id,
            'ditugaskan_oleh' => $admin->id,
            'jumlah_personil_tugas' => 2,
            'stage' => $stage,
        ]);
        if ($stage === 'menunggu') {
            $penugasan->forceFill(['created_at' => now()->subHours(3)])->save();
        }
    }

    $ringkasan = app(DashboardOperasionalService::class)->ringkasan([], $admin);
    $sisaKapasitas = $komunitas->fresh()->sisaKapasitas();

    expect($ringkasan['penugasan']['stage'])->toBe(array_fill_keys(Penugasan::STAGE, 1))
        ->and($ringkasan['penugasan']['aktif'])->toBe(count(Penugasan::STAGE_AKTIF))
        ->and($ringkasan['penugasan']['tingkat_penerimaan'])->toBe(80.0)
        ->and($ringkasan['penugasan']['terlambat'])->toBe(1)
        ->and($ringkasan['penugasan']['per_komunitas'][0]['sisa_kapasitas'])->toBe($sisaKapasitas);
});

test('ringkasan laporan menampilkan semua status termasuk nol dan filter tanggal wilayah', function () {
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
    $wilayah = Wilayah::firstOrFail();
    $komunitas = KomunitasRelawan::where('wilayah_id', $wilayah->id)->firstOrFail();
    $laporan = buatLaporanDashboard(['wilayah_id' => $wilayah->id, 'status' => 'menunggu_verifikasi', 'created_at' => '2026-11-15 10:00:00']);
    $penugasan = Penugasan::create([
        'laporan_banjir_id' => $laporan->id,
        'komunitas_relawan_id' => $komunitas->id,
        'ditugaskan_oleh' => $admin->id,
        'stage' => 'menunggu',
    ]);
    $penugasan->forceFill(['created_at' => '2026-11-15 10:00:00'])->save();

    $this->actingAs($admin)->get('/admin?wilayah_id='.$wilayah->id.'&date_from=2026-11-15&date_to=2026-11-15')
        ->assertOk()->assertViewHas('ringkasan', function ($ringkasan) {
            return $ringkasan['laporan']['total'] === 1
                && $ringkasan['laporan']['status']['menunggu_verifikasi'] === 1
                && $ringkasan['laporan']['status']['digabung'] === 0;
        });

    $this->actingAs($admin)->get('/admin?wilayah_id='.$wilayah->id.'&komunitas_id='.$komunitas->id.'&date_from=2026-11-15&date_to=2026-11-15')
        ->assertOk()->assertViewHas('ringkasan', fn ($ringkasan) => $ringkasan['laporan']['total'] === 1
            && $ringkasan['penugasan']['stage']['menunggu'] === 1);

    $this->actingAs($admin)->get('/admin?date_from=2026-11-16&date_to=2026-11-15')->assertSessionHasErrors('date_to');
});

test('komunitas tidak dapat mengubah scope dengan komunitas_id dari query', function () {
    $komunitas = KomunitasRelawan::firstOrFail();
    $lain = KomunitasRelawan::where('id', '!=', $komunitas->id)->firstOrFail();
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
    $laporanSendiri = buatLaporanDashboard(['wilayah_id' => $komunitas->wilayah_id, 'status' => 'terverifikasi']);
    $laporanMilikLain = buatLaporanDashboard(['wilayah_id' => $lain->wilayah_id, 'status' => 'terverifikasi']);
    Penugasan::create([
        'laporan_banjir_id' => $laporanSendiri->id,
        'komunitas_relawan_id' => $komunitas->id,
        'ditugaskan_oleh' => $admin->id,
        'stage' => 'menunggu',
    ]);
    Penugasan::create([
        'laporan_banjir_id' => $laporanMilikLain->id,
        'komunitas_relawan_id' => $lain->id,
        'ditugaskan_oleh' => $admin->id,
        'stage' => 'menunggu',
    ]);
    foreach ([$komunitas, $lain] as $pemilik) {
        $inventaris = Inventaris::create([
            'komunitas_relawan_id' => $pemilik->id,
            'nama_barang' => 'Stok '.$pemilik->id,
            'kategori' => 'pangan',
            'satuan' => 'dus',
            'stok_minimum' => 10,
        ]);
        MutasiStok::create(['inventaris_id' => $inventaris->id, 'jenis' => 'masuk', 'jumlah' => 5, 'tanggal' => now()]);
    }

    $response = $this->actingAs($komunitas->user)->get('/komunitas?komunitas_id='.$lain->id);
    $response->assertOk()->assertViewHas('ringkasan', fn ($ringkasan) => $ringkasan['laporan']['total'] === 1
        && $ringkasan['penugasan']['stage']['menunggu'] === 1
        && count($ringkasan['inventaris']['items']) === 1
        && $ringkasan['inventaris']['items'][0]->nama_komunitas === $komunitas->nama);
});

test('komunitas tanpa profil melihat ringkasan kosong', function () {
    $user = User::factory()->create([
        'role' => User::ROLE_KOMUNITAS,
        'is_active' => true,
        'wajib_ganti_sandi' => false,
        'email_verified_at' => now(),
    ]);

    $this->actingAs($user)->get('/komunitas')->assertOk()
        ->assertViewHas('ringkasan', fn ($ringkasan) => $ringkasan['laporan']['total'] === 0
            && $ringkasan['penugasan']['aktif'] === 0
            && $ringkasan['inventaris']['jumlah'] === ['aman' => 0, 'menipis' => 0, 'kritis' => 0])
        ->assertSee('Belum ada data');
});

test('stok agregat memakai mutasi masuk keluar dan tetap menampilkan level kritis', function () {
    $komunitas = KomunitasRelawan::firstOrFail();
    $inventaris = Inventaris::create([
        'komunitas_relawan_id' => $komunitas->id,
        'nama_barang' => 'Air mineral dashboard',
        'kategori' => 'pangan',
        'satuan' => 'dus',
        'stok_minimum' => 10,
    ]);
    MutasiStok::create(['inventaris_id' => $inventaris->id, 'jenis' => 'masuk', 'jumlah' => 8, 'tanggal' => now()]);
    MutasiStok::create(['inventaris_id' => $inventaris->id, 'jenis' => 'keluar', 'jumlah' => 3, 'tanggal' => now()]);
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();

    $this->actingAs($admin)->get('/admin')->assertOk()->assertViewHas('stokMenipis', function ($items) {
        $item = $items->firstWhere('nama_barang', 'Air mineral dashboard');

        return $item && (int) $item->stok_saat_ini === 5 && $item->level === 'kritis';
    });
});

test('filter periode stok menghitung saldo sampai tanggal akhir termasuk saldo awal', function () {
    $komunitas = KomunitasRelawan::firstOrFail();
    $inventaris = Inventaris::create([
        'komunitas_relawan_id' => $komunitas->id,
        'nama_barang' => 'Stok saldo awal',
        'kategori' => 'pangan',
        'satuan' => 'dus',
        'stok_minimum' => 10,
    ]);
    MutasiStok::create(['inventaris_id' => $inventaris->id, 'jenis' => 'masuk', 'jumlah' => 12, 'tanggal' => '2026-04-01']);
    MutasiStok::create(['inventaris_id' => $inventaris->id, 'jenis' => 'keluar', 'jumlah' => 4, 'tanggal' => '2026-04-09']);
    MutasiStok::create(['inventaris_id' => $inventaris->id, 'jenis' => 'masuk', 'jumlah' => 99, 'tanggal' => '2026-04-11']);
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();

    $ringkasan = app(DashboardOperasionalService::class)->ringkasan([
        'date_from' => '2026-04-08',
        'date_to' => '2026-04-10',
    ], $admin);
    $item = collect($ringkasan['inventaris']['items'])->firstWhere('id', $inventaris->id);

    expect((int) $item->stok_saat_ini)->toBe(8)->and($item->level)->toBe('menipis');
});

test('level stok agregat sama dengan accessor model untuk aman menipis kritis dan nol', function () {
    $komunitas = KomunitasRelawan::firstOrFail();
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
    $kasus = ['aman' => 12, 'menipis' => 8, 'kritis' => 5, 'nol' => 0];
    $idPerNama = [];

    foreach ($kasus as $nama => $stok) {
        $inventaris = Inventaris::create([
            'komunitas_relawan_id' => $komunitas->id,
            'nama_barang' => 'Uji level '.$nama,
            'kategori' => 'pangan',
            'satuan' => 'dus',
            'stok_minimum' => 10,
        ]);
        $idPerNama[$nama] = $inventaris->id;
        if ($stok > 0) {
            MutasiStok::create(['inventaris_id' => $inventaris->id, 'jenis' => 'masuk', 'jumlah' => $stok, 'tanggal' => now()]);
        }
    }

    $ringkasan = app(DashboardOperasionalService::class)->ringkasan([], $admin);
    expect($ringkasan['inventaris']['jumlah'])->toBe(['aman' => 1, 'menipis' => 1, 'kritis' => 2]);

    foreach ($idPerNama as $nama => $id) {
        $itemRingkasan = collect($ringkasan['inventaris']['items'])->firstWhere('id', $id);
        expect($itemRingkasan->level)->toBe(Inventaris::findOrFail($id)->level_stok);
    }
});

test('permintaan diajukan dan jumlah distribusi mengikuti filter tanggal', function () {
    $komunitas = KomunitasRelawan::firstOrFail();
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
    $laporan = buatLaporanDashboard(['wilayah_id' => $komunitas->wilayah_id, 'status' => 'terverifikasi']);
    $penugasan = Penugasan::create([
        'laporan_banjir_id' => $laporan->id,
        'komunitas_relawan_id' => $komunitas->id,
        'ditugaskan_oleh' => $admin->id,
        'stage' => 'menunggu',
    ]);
    $permintaan = PermintaanLogistik::create([
        'komunitas_relawan_id' => $komunitas->id,
        'penugasan_id' => $penugasan->id,
        'status' => 'diajukan',
    ]);
    $tanggal = now()->toDateString();
    DistribusiBantuan::create([
        'komunitas_relawan_id' => $komunitas->id,
        'permintaan_logistik_id' => $permintaan->id,
        'item' => 'Paket bantuan',
        'jumlah' => 7,
        'tanggal' => $tanggal,
    ]);

    $ringkasan = app(DashboardOperasionalService::class)->ringkasan([
        'date_from' => $tanggal,
        'date_to' => $tanggal,
    ], $admin);

    expect($ringkasan['logistik']['permintaan_diajukan'])->toBe(1)
        ->and($ringkasan['logistik']['total_distribusi'])->toBe(7);
});

test('paginasi laporan dan stok memakai nama halaman terpisah tanpa query stok per baris', function () {
    $komunitas = KomunitasRelawan::firstOrFail();
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
    for ($i = 0; $i < 11; $i++) {
        buatLaporanDashboard(['wilayah_id' => $komunitas->wilayah_id, 'status' => 'menunggu_verifikasi']);
        $inventaris = Inventaris::create([
            'komunitas_relawan_id' => $komunitas->id,
            'nama_barang' => 'Barang halaman '.$i,
            'kategori' => 'pangan',
            'satuan' => 'dus',
            'stok_minimum' => 10,
        ]);
        MutasiStok::create(['inventaris_id' => $inventaris->id, 'jenis' => 'masuk', 'jumlah' => 8, 'tanggal' => now()]);
    }

    $this->actingAs($admin)->get('/admin?page_laporan=2&page_stok=1')->assertOk()
        ->assertViewHas('laporanMendesak', fn ($paginator) => $paginator->currentPage() === 2)
        ->assertViewHas('stokMenipis', fn ($paginator) => $paginator->currentPage() === 1);

    DB::flushQueryLog();
    DB::enableQueryLog();
    app(DashboardOperasionalService::class)->stokMenipis([], $admin);
    $jumlahQuery = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($jumlahQuery)->toBeLessThanOrEqual(2);
});

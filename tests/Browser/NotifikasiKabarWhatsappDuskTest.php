<?php

use App\Models\KomunitasRelawan;
use App\Models\Penugasan;
use App\Models\User;
use App\Models\Wilayah;
use App\Notifications\LaporanBaruAdminNotification;
use App\Notifications\PenugasanRelawanNotification;
use Database\Factories\LaporanBanjirFactory;
use Database\Seeders\KomunitasDefaultSeeder;
use Database\Seeders\TemplateWhatsappSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

uses(DatabaseTruncation::class);

beforeEach(function () {
    $this->seed([WilayahSeeder::class, UserSeeder::class, KomunitasDefaultSeeder::class, TemplateWhatsappSeeder::class]);
    KomunitasRelawan::with('user')->get()->each(fn ($profil) => $profil->user->update(['wajib_ganti_sandi' => false]));
});

test('admin membuka pusat notifikasi, kabar whatsapp, dan mengelola template', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $wilayah = Wilayah::where('nama_kelurahan', 'Tirto')->firstOrFail();
    $laporan = LaporanBanjirFactory::new()->create([
        'wilayah_id' => $wilayah->id,
        'nomor_wa_pelapor' => '081234567890',
        'setuju_dihubungi' => true,
    ]);
    $admin->notify(new LaporanBaruAdminNotification($laporan->load('wilayah')));

    /** @var DuskTestCase $dusk */
    $dusk = $this;
    $dusk->browse(function (Browser $browser) use ($admin, $laporan) {
        $browser->loginAs($admin)->visit('/admin/notifikasi')
            ->assertVisible('@nav-notifikasi')
            ->assertVisible('@badge-notifikasi')
            ->assertSee($laporan->kode_pelacakan)
            ->visit('/admin/kabar-whatsapp')
            ->assertVisible('@kabar-row-'.$laporan->id)
            ->assertSee('0812-****-7890')
            ->assertDontSee('081234567890')
            ->click('@buka-kabar-'.$laporan->id)
            ->assertVisible('@pesan-kabar')
            ->assertVisible('@kirim-via-whatsapp')
            ->visit('/admin/template-whatsapp')
            ->click('@tambah-template')
            ->type('@judul-template', 'Template Dusk')
            ->select('@status-template', 'digabung')
            ->type('@isi-template', 'Laporan {kode} di {lokasi}. {keterangan}')
            ->assertSeeIn('@pratinjau-template', 'ALR-CONTOH')
            ->press('@simpan-template')
            ->assertSee('Template Dusk');
    });
});

test('komunitas melihat notifikasi miliknya dari sidebar', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $profil = KomunitasRelawan::where('nama', 'Komunitas Relawan Tirto')->firstOrFail();
    $wilayah = Wilayah::where('nama_kelurahan', 'Tirto')->firstOrFail();
    $laporan = LaporanBanjirFactory::new()->create(['wilayah_id' => $wilayah->id, 'status' => 'ditugaskan']);
    $tugas = Penugasan::create([
        'laporan_banjir_id' => $laporan->id,
        'komunitas_relawan_id' => $profil->id,
        'ditugaskan_oleh' => $admin->id,
        'stage' => 'menunggu',
    ])->load(['laporanBanjir', 'komunitasRelawan']);
    $profil->user->notify(new PenugasanRelawanNotification($tugas));

    /** @var DuskTestCase $dusk */
    $dusk = $this;
    $dusk->browse(function (Browser $browser) use ($profil, $laporan) {
        $browser->loginAs($profil->user)->visit('/komunitas/notifikasi')
            ->assertVisible('@nav-notifikasi')
            ->assertVisible('@badge-notifikasi')
            ->assertSee($laporan->kode_pelacakan)
            ->assertVisible('@notifikasi-baca-semua');
    });
});

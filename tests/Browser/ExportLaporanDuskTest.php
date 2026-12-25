<?php

use App\Models\KomunitasRelawan;
use App\Models\Penugasan;
use App\Models\User;
use App\Models\Wilayah;
use Database\Factories\LaporanBanjirFactory;
use Database\Seeders\KomunitasDefaultSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

uses(DatabaseTruncation::class);

beforeEach(function () {
    $this->seed([WilayahSeeder::class, UserSeeder::class, KomunitasDefaultSeeder::class]);
    KomunitasRelawan::with('user')->get()->each(fn ($profil) => $profil->user->update(['wajib_ganti_sandi' => false]));
});

test('dashboard meneruskan filter ke tautan ekspor dan menampilkan pesan data kosong', function () {
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
    $profil = KomunitasRelawan::firstOrFail();
    $komunitas = $profil->user;
    $wilayah = Wilayah::findOrFail($profil->wilayah_id);
    $laporan = LaporanBanjirFactory::new()->create([
        'wilayah_id' => $wilayah->id,
        'created_at' => '2026-04-10 09:00:00',
        'updated_at' => '2026-04-10 09:00:00',
    ]);
    Penugasan::create([
        'laporan_banjir_id' => $laporan->id,
        'komunitas_relawan_id' => $profil->id,
        'ditugaskan_oleh' => $admin->id,
        'stage' => 'diterima',
    ]);

    /** @var DuskTestCase $dusk */
    $dusk = $this;
    $dusk->browse(function (Browser $browser) use ($admin, $komunitas, $wilayah) {
        $browser->loginAs($admin)->visit('/admin?wilayah_id='.$wilayah->id.'&date_from=2026-04-10&date_to=2026-04-10')
            ->assertVisible('@export-modul')->assertVisible('@export-pdf')->assertVisible('@export-excel')
            ->assertAttributeContains('@export-pdf', 'href', 'wilayah_id='.$wilayah->id)
            ->assertAttributeContains('@export-pdf', 'href', 'date_from=2026-04-10')
            ->assertAttributeContains('@export-pdf', 'href', 'date_to=2026-04-10')
            ->select('@export-modul', 'penugasan')
            ->assertAttributeContains('@export-pdf', 'href', 'modul=penugasan')
            ->assertAttributeContains('@export-excel', 'href', 'format=xlsx')
            ->clickAndWaitForReload('@filter-reset')
            ->select('@export-modul', 'logistik')
            ->assertAttributeContains('@export-pdf', 'href', 'modul=logistik');

        $browser->loginAs($komunitas)->visit('/komunitas?wilayah_id='.$wilayah->id)
            ->assertVisible('@export-pdf')->assertMissing('@filter-komunitas')
            ->assertAttributeContains('@export-pdf', 'href', 'wilayah_id='.$wilayah->id)
            ->select('@export-modul', 'laporan_banjir')
            ->assertAttributeContains('@export-pdf', 'href', 'modul=laporan_banjir');
    });
});

test('dashboard menampilkan pesan jelas saat ekspor tidak punya baris data', function () {
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();

    /** @var DuskTestCase $dusk */
    $dusk = $this;
    $dusk->browse(function (Browser $browser) use ($admin) {
        $browser->loginAs($admin)->visit('/admin')
            ->clickAndWaitForReload('@export-pdf')
            ->assertSee('Tidak ada data untuk filter yang dipilih.');
    });
});

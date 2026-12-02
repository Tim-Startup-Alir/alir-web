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
    KomunitasRelawan::with('user')->get()->each(fn ($komunitas) => $komunitas->user->update(['wajib_ganti_sandi' => false]));
});

test('dashboard operasional tampil untuk admin dan komunitas dengan filter dan grafik', function () {
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
    $profil = KomunitasRelawan::firstOrFail();
    $komunitas = $profil->user;
    $wilayah = Wilayah::findOrFail($profil->wilayah_id);
    $laporan = LaporanBanjirFactory::new()->create(['wilayah_id' => $wilayah->id, 'status' => 'menunggu_verifikasi']);
    $wilayahLain = Wilayah::where('id', '!=', $wilayah->id)->firstOrFail();
    LaporanBanjirFactory::new()->create(['wilayah_id' => $wilayahLain->id, 'status' => 'menunggu_verifikasi']);
    foreach (range(1, 11) as $_) {
        LaporanBanjirFactory::new()->create(['wilayah_id' => $wilayah->id, 'status' => 'menunggu_verifikasi']);
    }
    Penugasan::create([
        'laporan_banjir_id' => $laporan->id,
        'komunitas_relawan_id' => $profil->id,
        'ditugaskan_oleh' => $admin->id,
        'stage' => 'menunggu',
        'created_at' => now()->subHours(4),
    ]);

    /** @var DuskTestCase $dusk */
    $dusk = $this;
    $dusk->browse(function (Browser $browser) use ($admin, $komunitas, $wilayah) {
        $browser->loginAs($admin)->assertAuthenticatedAs($admin)->visit('/admin');
        $browser->assertSee('Ringkasan Operasional')->assertSee('Status laporan')
            ->assertSeeIn('@jumlah-laporan', '13')->assertVisible('@filter-wilayah')
            ->assertVisible('@grafik-status')->assertVisible('@grafik-penugasan')
            ->select('@filter-wilayah', (string) $wilayah->id)
            ->waitForReload(fn ($browser) => $browser->press('@filter-terapkan'))
            ->assertSeeIn('@jumlah-laporan', '12')
            ->waitForReload(fn ($browser) => $browser->clickLink('2'))
            ->assertQueryStringHas('page_laporan', '2')
            ->clickAndWaitForReload('@filter-reset')->assertSeeIn('@jumlah-laporan', '13');

        $browser->loginAs($komunitas)->visit('/komunitas')
            ->assertVisible('@filter-wilayah')->assertSee('Penugasan aktif')
            ->assertMissing('@filter-komunitas')->assertSeeIn('@jumlah-laporan', '1')
            ->select('@filter-wilayah', (string) $wilayah->id)
            ->waitForReload(fn ($browser) => $browser->press('@filter-terapkan'))
            ->assertSeeIn('@jumlah-laporan', '1');
    });
});

<?php

use App\Models\KomunitasRelawan;
use App\Models\Penugasan;
use App\Models\PermintaanLogistik;
use App\Models\TransaksiDonasi;
use App\Models\User;
use App\Models\Wilayah;
use App\Models\WishlistDonasi;
use App\Notifications\DonasiBerhasilNotification;
use App\Notifications\LaporanBaruAdminNotification;
use App\Notifications\PenugasanDiresponsAdminNotification;
use App\Notifications\PenugasanRelawanNotification;
use App\Notifications\PermintaanLogistikNotification;
use App\Notifications\StatusPenangananNotification;
use App\Services\NotifikasiService;
use App\Services\PenugasanRelawanService;
use Database\Factories\LaporanBanjirFactory;
use Database\Seeders\KomunitasDefaultSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-12-01 10:00:00');
    $this->seed([WilayahSeeder::class, UserSeeder::class, KomunitasDefaultSeeder::class]);
    KomunitasRelawan::with('user')->get()->each(fn ($profil) => $profil->user->update(['wajib_ganti_sandi' => false]));
});

afterEach(function () {
    Carbon::setTestNow();
});

function tugasUntukTesNotifikasi(string $stage = 'menunggu'): Penugasan
{
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $komunitas = KomunitasRelawan::where('nama', 'Komunitas Relawan Tirto')->firstOrFail();
    $wilayah = Wilayah::where('nama_kelurahan', 'Tirto')->firstOrFail();
    $laporan = LaporanBanjirFactory::new()->create([
        'wilayah_id' => $wilayah->id,
        'status' => 'ditugaskan',
        'alamat_singkat' => 'Jalan Notifikasi',
    ]);

    return Penugasan::create([
        'laporan_banjir_id' => $laporan->id,
        'komunitas_relawan_id' => $komunitas->id,
        'ditugaskan_oleh' => $admin->id,
        'jumlah_personil_tugas' => 2,
        'stage' => $stage,
    ])->load(['laporanBanjir', 'komunitasRelawan']);
}

test('admin menerima notifikasi setelah komunitas merespons dan memperbarui progres', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $komunitas = KomunitasRelawan::where('nama', 'Komunitas Relawan Tirto')->firstOrFail();
    $tugas = tugasUntukTesNotifikasi();
    $service = app(PenugasanRelawanService::class);

    $tugas = $service->responKomunitas($tugas, $komunitas, 'diterima', null);
    expect($admin->notifications()->where('type', PenugasanDiresponsAdminNotification::class)->count())->toBe(1);

    foreach (['menuju_lokasi', 'ditangani', 'selesai'] as $stage) {
        $tugas = $service->perbaruiProgresKomunitas($tugas, $komunitas, $stage, null);
    }

    expect($admin->notifications()->where('type', StatusPenangananNotification::class)->count())->toBe(3);
});

test('penolakan penugasan memberi tahu admin aktif dan transisi tidak sah tidak memberi notifikasi', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $komunitas = KomunitasRelawan::where('nama', 'Komunitas Relawan Tirto')->firstOrFail();
    $tugas = tugasUntukTesNotifikasi();
    $service = app(PenugasanRelawanService::class);

    $service->responKomunitas($tugas, $komunitas, 'ditolak', 'Tim sudah bertugas.');
    expect($admin->notifications()->where('type', PenugasanDiresponsAdminNotification::class)->count())->toBe(1);

    $tugasSalah = tugasUntukTesNotifikasi();
    try {
        $service->perbaruiProgresKomunitas($tugasSalah, $komunitas, 'ditangani', null);
    } catch (ValidationException) {
    }

    expect($admin->notifications()->where('type', StatusPenangananNotification::class)->count())->toBe(0);
});

test('notifikasi database hanya tampil dan dapat ditandai oleh pemiliknya', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $komunitas = KomunitasRelawan::where('nama', 'Komunitas Relawan Tirto')->firstOrFail()->user;
    $wilayah = Wilayah::where('nama_kelurahan', 'Tirto')->firstOrFail();
    $laporan = LaporanBanjirFactory::new()->create(['wilayah_id' => $wilayah->id]);
    $admin->notify(new LaporanBaruAdminNotification($laporan->load('wilayah')));
    $milikAdmin = $admin->notifications()->firstOrFail();
    $komunitas->notify(new PenugasanRelawanNotification(tugasUntukTesNotifikasi()));
    $milikKomunitas = $komunitas->notifications()->firstOrFail();

    $this->actingAs($admin)->get(route('admin.notifikasi.index'))
        ->assertOk()->assertSee($laporan->kode_pelacakan)->assertDontSee($milikKomunitas->id);
    $this->patch(route('admin.notifikasi.baca', $milikKomunitas->id))->assertNotFound();
    $this->patch(route('admin.notifikasi.baca', $milikAdmin->id))->assertRedirect();
    expect($admin->notifications()->whereKey($milikAdmin->id)->first()->read_at)->not->toBeNull();

    $this->actingAs($komunitas)->get(route('komunitas.notifikasi.index'))
        ->assertOk()->assertSee('penugasan');
    $this->patch(route('komunitas.notifikasi.baca', $milikKomunitas->id))->assertRedirect();
    expect($komunitas->notifications()->whereKey($milikKomunitas->id)->first()->read_at)->not->toBeNull();

    $komunitas->notify(new PenugasanRelawanNotification(tugasUntukTesNotifikasi()));
    $this->post(route('komunitas.notifikasi.baca-semua'))->assertRedirect();
    expect($komunitas->unreadNotifications()->count())->toBe(0);
});

test('filter notifikasi belum dibaca, tandai semua, dan paginasi bekerja', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $wilayah = Wilayah::where('nama_kelurahan', 'Tirto')->firstOrFail();

    foreach (range(1, 16) as $nomor) {
        $laporan = LaporanBanjirFactory::new()->create(['wilayah_id' => $wilayah->id]);
        $admin->notify(new LaporanBaruAdminNotification($laporan->load('wilayah')));
        if ($nomor === 1) {
            $admin->notifications()->latest()->firstOrFail()->markAsRead();
        }
    }

    $this->actingAs($admin)->get(route('admin.notifikasi.index'))
        ->assertOk()->assertViewHas('notifikasi', fn ($items) => $items->total() === 15 && $items->perPage() === 15);
    $this->get(route('admin.notifikasi.index', ['status' => 'semua']))
        ->assertOk()->assertViewHas('notifikasi', fn ($items) => $items->total() === 16);
    $this->post(route('admin.notifikasi.baca-semua'))->assertRedirect();

    expect($admin->unreadNotifications()->count())->toBe(0);
});

test('method hook logistik hanya memberi tahu penerima yang tepat', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $komunitas = KomunitasRelawan::where('nama', 'Komunitas Relawan Tirto')->firstOrFail();
    $tugas = tugasUntukTesNotifikasi();
    $permintaan = PermintaanLogistik::query()->create([
        'komunitas_relawan_id' => $komunitas->id,
        'penugasan_id' => $tugas->id,
        'status' => 'diajukan',
    ]);
    $service = app(NotifikasiService::class);

    $service->permintaanLogistikDiajukan($permintaan);
    expect($admin->notifications()->where('type', PermintaanLogistikNotification::class)->count())->toBe(1);

    $permintaan->update(['status' => 'disetujui']);
    $service->permintaanLogistikDiproses($permintaan->fresh());
    expect($komunitas->user->notifications()->where('type', PermintaanLogistikNotification::class)->count())->toBe(1);
});

test('method hook donasi memberi tahu admin dan pemilik wishlist hanya saat berhasil', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $komunitas = KomunitasRelawan::where('nama', 'Komunitas Relawan Tirto')->firstOrFail();
    $wishlist = WishlistDonasi::query()->create([
        'komunitas_relawan_id' => $komunitas->id,
        'nama_barang' => 'Paket makanan',
        'harga_satuan' => 50000,
        'target_jumlah' => 10,
        'satuan' => 'paket',
        'kategori' => 'pangan',
    ]);
    $transaksi = TransaksiDonasi::query()->create([
        'wishlist_donasi_id' => $wishlist->id,
        'order_id' => 'ORDER-UJI-NOTIFIKASI',
        'nominal' => 50000,
        'status_pembayaran' => 'pending',
    ]);
    $service = app(NotifikasiService::class);
    $service->donasiBerhasil($transaksi);
    expect($admin->notifications()->count())->toBe(0);

    $transaksi->update(['status_pembayaran' => 'berhasil']);
    $service->donasiBerhasil($transaksi->fresh());

    expect($admin->notifications()->where('type', DonasiBerhasilNotification::class)->count())->toBe(1)
        ->and($komunitas->user->notifications()->where('type', DonasiBerhasilNotification::class)->count())->toBe(1);
});

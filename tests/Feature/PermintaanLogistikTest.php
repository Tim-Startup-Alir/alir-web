<?php

use App\Models\DetailPermintaan;
use App\Models\Inventaris;
use App\Models\KomunitasRelawan;
use App\Models\Penugasan;
use App\Models\PermintaanLogistik;
use App\Models\User;
use App\Models\Wilayah;
use App\Notifications\PermintaanLogistikNotification;
use Database\Factories\LaporanBanjirFactory;
use Database\Seeders\KomunitasDefaultSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([WilayahSeeder::class, UserSeeder::class, KomunitasDefaultSeeder::class]);
    $this->user = User::where('email', 'komunitas.tirto@alir.test')->firstOrFail();
    $this->user->update(['wajib_ganti_sandi' => false]);
    $this->komunitas = $this->user->komunitasRelawan;
    $this->admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $this->actingAs($this->user);
});

function buatPenugasanUntukPermintaan(KomunitasRelawan $komunitas, User $admin): Penugasan
{
    $wilayah = Wilayah::findOrFail($komunitas->wilayah_id);
    $laporan = LaporanBanjirFactory::new()
        ->koordinat((float) $wilayah->latitude, (float) $wilayah->longitude)
        ->create([
            'wilayah_id' => $wilayah->id,
            'status' => 'terverifikasi',
            'alamat_singkat' => 'Jalan Logistik Tirto',
        ]);

    return Penugasan::create([
        'laporan_banjir_id' => $laporan->id,
        'komunitas_relawan_id' => $komunitas->id,
        'ditugaskan_oleh' => $admin->id,
        'jumlah_personil_tugas' => 2,
        'stage' => 'diterima',
    ]);
}

function buatInventarisPermintaan(KomunitasRelawan $komunitas, string $nama, int $stok): Inventaris
{
    $item = $komunitas->inventaris()->create([
        'nama_barang' => $nama,
        'kategori' => 'pangan',
        'satuan' => 'paket',
        'stok_minimum' => 2,
    ]);
    if ($stok > 0) {
        $item->mutasiStok()->create([
            'jenis' => 'masuk',
            'jumlah' => $stok,
            'keterangan' => 'Bantuan awal',
            'tanggal' => now(),
        ]);
    }

    return $item;
}

function dataPermintaanLogistik(Penugasan $penugasan, array $items, string $intent = 'ajukan'): array
{
    return [
        'intent' => $intent,
        'penugasan_id' => $penugasan->id,
        'keterangan' => 'Kebutuhan warga terdampak',
        'items' => $items,
    ];
}

test('community sees available stock and submits a request to an assigned report', function () {
    $item = buatInventarisPermintaan($this->komunitas, 'Paket makanan', 10);
    $penugasan = buatPenugasanUntukPermintaan($this->komunitas, $this->admin);

    $this->get(route('komunitas.permintaan-logistik.create'))
        ->assertOk()
        ->assertSee('10 paket tersedia')
        ->assertDontSee('@if')
        ->assertDontSee('@endif');

    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik($penugasan, [
        ['inventaris_id' => $item->id, 'jumlah_diminta' => 4],
    ]))->assertRedirect();

    $permintaan = PermintaanLogistik::with('detail')->firstOrFail();
    expect($permintaan->status)->toBe('diajukan')
        ->and($permintaan->keterangan)->toBe('Kebutuhan warga terdampak')
        ->and($permintaan->diajukan_pada)->not->toBeNull()
        ->and($permintaan->detail)->toHaveCount(1)
        ->and((int) $permintaan->detail->first()->jumlah_diminta)->toBe(4);
    expect($item->fresh()->stok)->toBe(10);
    $this->get(route('komunitas.permintaan-logistik.index'))
        ->assertOk()
        ->assertSee($permintaan->kode_permintaan)
        ->assertSee('Paket makanan');
    $this->get(route('komunitas.permintaan-logistik.show', $permintaan))
        ->assertOk()
        ->assertSee('Kebutuhan warga terdampak')
        ->assertSee('Jalan Logistik Tirto');
    $this->assertDatabaseHas('notifications', [
        'notifiable_id' => $this->admin->id,
        'notifiable_type' => User::class,
    ]);
});

test('admin can search and filter requests while drafts stay out of the list', function () {
    $item = buatInventarisPermintaan($this->komunitas, 'Beras pencarian', 10);
    $penugasan = buatPenugasanUntukPermintaan($this->komunitas, $this->admin);
    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik($penugasan, [
        ['inventaris_id' => $item->id, 'jumlah_diminta' => 2],
    ]))->assertRedirect();
    $submitted = PermintaanLogistik::firstOrFail();

    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik(
        $penugasan,
        [['inventaris_id' => $item->id, 'jumlah_diminta' => 3]],
        'draft'
    ))->assertRedirect();
    $draft = PermintaanLogistik::latest('id')->firstOrFail();

    $this->actingAs($this->admin)
        ->get(route('admin.permintaan-logistik.index', ['q' => 'Beras pencarian', 'status' => 'diajukan']))
        ->assertOk()
        ->assertSee($submitted->kode_permintaan)
        ->assertDontSee($draft->kode_permintaan);
});

test('admin can search by request code and list UI hides internal identifiers', function () {
    $item = buatInventarisPermintaan($this->komunitas, 'Beras kode', 10);
    $penugasan = buatPenugasanUntukPermintaan($this->komunitas, $this->admin);
    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik($penugasan, [
        ['inventaris_id' => $item->id, 'jumlah_diminta' => 2],
    ]))->assertRedirect();
    $submitted = PermintaanLogistik::firstOrFail();

    $communityResponse = $this->actingAs($this->user)
        ->get(route('komunitas.permintaan-logistik.index'))
        ->assertOk()
        ->assertSee($submitted->kode_permintaan)
        ->assertSee('Barang')
        ->assertSee('Jumlah')
        ->assertSee('Titik laporan')
        ->assertSee('Dibuat')
        ->assertSee('Status')
        ->assertSee('Detail')
        ->assertSee('class="permintaan-status-badge" data-status="diajukan"', false);
    $communityHtml = $communityResponse->getContent();
    expect(strpos($communityHtml, '<th>ID</th>'))
        ->toBeLessThan(strpos($communityHtml, '<th>Barang</th>'))
        ->and(strpos($communityHtml, '<th>Dibuat</th>'))
        ->toBeLessThan(strpos($communityHtml, '<th class="text-center">Status</th>'))
        ->and(strpos($communityHtml, '<th class="text-center">Status</th>'))
        ->toBeLessThan(strpos($communityHtml, 'Aksi</th>'));

    $adminResponse = $this->actingAs($this->admin)
        ->get(route('admin.permintaan-logistik.index', ['q' => $submitted->kode_permintaan]))
        ->assertOk()
        ->assertSee($submitted->kode_permintaan)
        ->assertSee('class="permintaan-status-badge" data-status="diajukan"', false)
        ->assertSee('Nama Komunitas')
        ->assertSee('Tanggal Pengajuan')
        ->assertSee('Jenis Barang')
        ->assertSee('Cari kode permintaan atau nama komunitas...')
        ->assertSee('Tim Startup ALIR')
        ->assertDontSee('F-06')
        ->assertDontSee('PBI-018')
        ->assertDontSee('Daftar ini hanya menampilkan permintaan');
    $adminHtml = $adminResponse->getContent();
    expect(strpos($adminHtml, '<th>ID</th>'))
        ->toBeLessThan(strpos($adminHtml, '<th>Nama Komunitas</th>'))
        ->and(strpos($adminHtml, '<th class="text-center">Status</th>'))
        ->toBeLessThan(strpos($adminHtml, 'Aksi</th>'));

    $this->get(route('admin.permintaan-logistik.show', $submitted))
        ->assertOk()
        ->assertSee($submitted->kode_permintaan)
        ->assertSee('class="permintaan-status-badge" data-status="diajukan"', false)
        ->assertSee('Minimum stok')
        ->assertSee('Status stok')
        ->assertSee('Riwayat mutasi relevan')
        ->assertSee('Bantuan awal')
        ->assertDontSee('#'.$submitted->id);
});

test('request rejects quantities above available stock and items from another community', function () {
    $item = buatInventarisPermintaan($this->komunitas, 'Beras', 3);
    $penugasan = buatPenugasanUntukPermintaan($this->komunitas, $this->admin);
    $komunitasLain = KomunitasRelawan::where('id', '!=', $this->komunitas->id)->firstOrFail();
    $barangLain = buatInventarisPermintaan($komunitasLain, 'Tenda', 10);

    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik($penugasan, [
        ['inventaris_id' => $item->id, 'jumlah_diminta' => 4],
    ]))->assertSessionHasErrors('items.0.jumlah_diminta');

    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik($penugasan, [
        ['inventaris_id' => $barangLain->id, 'jumlah_diminta' => 1],
    ]))->assertSessionHasErrors('items');

    expect(PermintaanLogistik::count())->toBe(0);
});

test('community cannot request logistics for another community assignment', function () {
    $other = KomunitasRelawan::where('id', '!=', $this->komunitas->id)->firstOrFail();
    $item = buatInventarisPermintaan($this->komunitas, 'Bantuan pangan', 10);
    $penugasanLain = buatPenugasanUntukPermintaan($other, $this->admin);

    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik($penugasanLain, [
        ['inventaris_id' => $item->id, 'jumlah_diminta' => 2],
    ]))->assertNotFound();

    expect(PermintaanLogistik::count())->toBe(0);
});

test('community may cancel a request only before it is processed', function () {
    $item = buatInventarisPermintaan($this->komunitas, 'Air minum', 10);
    $penugasan = buatPenugasanUntukPermintaan($this->komunitas, $this->admin);
    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik($penugasan, [
        ['inventaris_id' => $item->id, 'jumlah_diminta' => 2],
    ]))->assertRedirect();
    $permintaan = PermintaanLogistik::firstOrFail();

    $this->patch(route('komunitas.permintaan-logistik.cancel', $permintaan))->assertRedirect();
    expect($permintaan->fresh()->status)->toBe('dibatalkan');

    $this->patch(route('komunitas.permintaan-logistik.cancel', $permintaan))
        ->assertSessionHasErrors('permintaan');
    $this->assertDatabaseCount('notifications', 2);
});

test('community can save an over-stock draft without notifying admin', function () {
    $item = buatInventarisPermintaan($this->komunitas, 'Beras draft', 3);
    $penugasan = buatPenugasanUntukPermintaan($this->komunitas, $this->admin);

    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik(
        $penugasan,
        [['inventaris_id' => $item->id, 'jumlah_diminta' => 5]],
        'draft'
    ))->assertRedirect();

    $draft = PermintaanLogistik::with('detail')->firstOrFail();
    expect($draft->status)->toBe('draft')
        ->and($draft->diajukan_pada)->toBeNull()
        ->and((int) $draft->detail->first()->jumlah_diminta)->toBe(5)
        ->and($item->fresh()->stok)->toBe(3);
    $this->assertDatabaseCount('notifications', 0);
    $this->actingAs($this->admin)->get(route('admin.permintaan-logistik.index'))
        ->assertOk()
        ->assertDontSee('#'.$draft->id);
});

test('draft edit checks current stock only when submitted', function () {
    $item = buatInventarisPermintaan($this->komunitas, 'Air draft', 5);
    $penugasan = buatPenugasanUntukPermintaan($this->komunitas, $this->admin);
    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik(
        $penugasan,
        [['inventaris_id' => $item->id, 'jumlah_diminta' => 7]],
        'draft'
    ))->assertRedirect();
    $draft = PermintaanLogistik::with('detail')->firstOrFail();

    $this->get(route('komunitas.permintaan-logistik.edit', $draft))
        ->assertOk()
        ->assertSee('Simpan Draft')
        ->assertSee('Simpan & Ajukan', false);
    $this->put(route('komunitas.permintaan-logistik.update', $draft), dataPermintaanLogistik(
        $penugasan,
        [['inventaris_id' => $item->id, 'jumlah_diminta' => 7]]
    ))->assertSessionHasErrors('items.0.jumlah_diminta');
    expect($draft->fresh()->status)->toBe('draft')
        ->and((int) $draft->detail()->first()->jumlah_diminta)->toBe(7);
    $this->assertDatabaseCount('notifications', 0);

    $this->put(route('komunitas.permintaan-logistik.update', $draft), dataPermintaanLogistik(
        $penugasan,
        [['inventaris_id' => $item->id, 'jumlah_diminta' => 4]]
    ))->assertRedirect();
    expect($draft->fresh()->status)->toBe('diajukan')
        ->and((int) $draft->detail()->first()->jumlah_diminta)->toBe(4)
        ->and($item->fresh()->stok)->toBe(5);
    $this->assertDatabaseCount('notifications', 1);
});

test('community can pull a submitted request back to draft and resubmit it', function () {
    $item = buatInventarisPermintaan($this->komunitas, 'Selimut revisi', 10);
    $penugasan = buatPenugasanUntukPermintaan($this->komunitas, $this->admin);
    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik($penugasan, [
        ['inventaris_id' => $item->id, 'jumlah_diminta' => 6],
    ]))->assertRedirect();
    $permintaan = PermintaanLogistik::with('detail')->firstOrFail();

    $this->patch(route('komunitas.permintaan-logistik.revert-to-draft', $permintaan))->assertRedirect();
    expect($permintaan->fresh()->status)->toBe('draft')
        ->and((int) $permintaan->detail->first()->fresh()->jumlah_diminta)->toBe(6);
    $this->assertDatabaseCount('notifications', 2);
    $this->assertDatabaseHas('notifications', [
        'notifiable_id' => $this->admin->id,
        'notifiable_type' => User::class,
    ]);
    $notifikasiTarik = $this->admin->unreadNotifications()
        ->where('type', PermintaanLogistikNotification::class)
        ->where('data->acara', 'ditarik')
        ->firstOrFail();
    expect($notifikasiTarik->data['acara'])->toBe('ditarik');

    $this->actingAs($this->admin)
        ->get(route('admin.permintaan-logistik.index'))
        ->assertOk()
        ->assertSee($notifikasiTarik->data['pesan'])
        ->assertSee('2 belum dibaca')
        ->assertDontSee('nav-permintaan-logistik-notification-badge');
    $this->get(route('admin.permintaan-logistik.show', $permintaan))
        ->assertOk();
    expect($notifikasiTarik->fresh()->read_at)->not->toBeNull();

    $this->actingAs($this->user);
    $this->put(route('komunitas.permintaan-logistik.update', $permintaan), dataPermintaanLogistik(
        $penugasan,
        [['inventaris_id' => $item->id, 'jumlah_diminta' => 10]],
        'draft'
    ))->assertRedirect();
    expect($permintaan->fresh()->status)->toBe('draft')
        ->and((int) $permintaan->detail->first()->fresh()->jumlah_diminta)->toBe(10);

    $this->patch(route('komunitas.permintaan-logistik.submit', $permintaan))->assertRedirect();
    expect($permintaan->fresh()->status)->toBe('diajukan')
        ->and($permintaan->fresh()->diajukan_pada)->not->toBeNull()
        ->and((int) $permintaan->detail->first()->fresh()->jumlah_diminta)->toBe(10)
        ->and($item->fresh()->stok)->toBe(10);
    $this->assertDatabaseCount('notifications', 3);
});

test('community can edit a draft when its original assignment is no longer active', function () {
    $item = buatInventarisPermintaan($this->komunitas, 'Selimut draft', 10);
    $penugasanLama = buatPenugasanUntukPermintaan($this->komunitas, $this->admin);
    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik($penugasanLama, [
        ['inventaris_id' => $item->id, 'jumlah_diminta' => 6],
    ]))->assertRedirect();
    $permintaan = PermintaanLogistik::with('detail')->firstOrFail();

    $penugasanLama->delete();
    $this->patch(route('komunitas.permintaan-logistik.revert-to-draft', $permintaan))->assertRedirect();
    $this->get(route('komunitas.permintaan-logistik.edit', $permintaan))
        ->assertOk()
        ->assertSee('value="'.$penugasanLama->id.'" selected', false)
        ->assertSee('value="6"', false);

    $this->put(route('komunitas.permintaan-logistik.update', $permintaan), dataPermintaanLogistik(
        $penugasanLama,
        [['inventaris_id' => $item->id, 'jumlah_diminta' => 10]],
        'draft'
    ))->assertRedirect();
    expect($permintaan->fresh()->status)->toBe('draft')
        ->and((int) $permintaan->detail->first()->fresh()->jumlah_diminta)->toBe(10);

    $penugasanBaru = buatPenugasanUntukPermintaan($this->komunitas, $this->admin);
    $this->put(route('komunitas.permintaan-logistik.update', $permintaan), dataPermintaanLogistik(
        $penugasanBaru,
        [['inventaris_id' => $item->id, 'jumlah_diminta' => 10]],
        'draft'
    ))->assertRedirect();
    $this->patch(route('komunitas.permintaan-logistik.submit', $permintaan))->assertRedirect();

    expect($permintaan->fresh()->status)->toBe('diajukan')
        ->and((int) $permintaan->detail->first()->fresh()->jumlah_diminta)->toBe(10)
        ->and($item->fresh()->stok)->toBe(10);
});

test('processed requests cannot be returned to draft and cancelled requests are terminal', function () {
    $item = buatInventarisPermintaan($this->komunitas, 'Tenda status', 10);
    $penugasan = buatPenugasanUntukPermintaan($this->komunitas, $this->admin);
    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik($penugasan, [
        ['inventaris_id' => $item->id, 'jumlah_diminta' => 3],
    ]))->assertRedirect();
    $permintaan = PermintaanLogistik::with('detail')->firstOrFail();

    $this->actingAs($this->admin)->post(route('admin.permintaan-logistik.approve', $permintaan))->assertRedirect();
    $this->actingAs($this->user)
        ->patch(route('komunitas.permintaan-logistik.revert-to-draft', $permintaan))
        ->assertSessionHasErrors('permintaan');
    expect($permintaan->fresh()->status)->toBe('disetujui');

    $second = buatInventarisPermintaan($this->komunitas, 'Air status', 10);
    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik($penugasan, [
        ['inventaris_id' => $second->id, 'jumlah_diminta' => 2],
    ]))->assertRedirect();
    $cancelled = PermintaanLogistik::latest('id')->firstOrFail();
    $this->patch(route('komunitas.permintaan-logistik.cancel', $cancelled))->assertRedirect();

    $this->get(route('komunitas.permintaan-logistik.edit', $cancelled))->assertNotFound();
    $this->patch(route('komunitas.permintaan-logistik.submit', $cancelled))->assertSessionHasErrors('permintaan');
    expect($cancelled->fresh()->status)->toBe('dibatalkan');
});

test('admin can partially approve and community receives a decision notification', function () {
    $item = buatInventarisPermintaan($this->komunitas, 'Paket makanan', 10);
    $penugasan = buatPenugasanUntukPermintaan($this->komunitas, $this->admin);
    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik($penugasan, [
        ['inventaris_id' => $item->id, 'jumlah_diminta' => 6],
    ]))->assertRedirect();
    $permintaan = PermintaanLogistik::with('detail')->firstOrFail();

    $this->actingAs($this->admin)
        ->get(route('admin.permintaan-logistik.show', $permintaan))
        ->assertOk()
        ->assertSee('10')
        ->assertSee('Setujui Penuh')
        ->assertSee('Setujui sebagian');
    $this->post(route('admin.permintaan-logistik.approve', $permintaan), [
        'jumlah_disetujui' => [$permintaan->detail->first()->id => 4],
    ])->assertRedirect();

    expect($permintaan->fresh()->status)->toBe('disetujui_sebagian')
        ->and((int) $permintaan->detail->first()->fresh()->jumlah_disetujui)->toBe(4);
    expect($this->user->unreadNotifications()->latest()->first()->data['pesan'])
        ->toContain('Paket makanan: 4 paket');
    $this->assertDatabaseHas('notifications', [
        'notifiable_id' => $this->user->id,
        'notifiable_type' => User::class,
    ]);
});

test('admin can approve every requested item in full', function () {
    $item = buatInventarisPermintaan($this->komunitas, 'Paket makanan', 10);
    $penugasan = buatPenugasanUntukPermintaan($this->komunitas, $this->admin);
    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik($penugasan, [
        ['inventaris_id' => $item->id, 'jumlah_diminta' => 5],
    ]))->assertRedirect();
    $permintaan = PermintaanLogistik::with('detail')->firstOrFail();

    $this->actingAs($this->admin)
        ->post(route('admin.permintaan-logistik.approve', $permintaan), ['keputusan' => 'penuh'])
        ->assertRedirect();

    expect($permintaan->fresh()->status)->toBe('disetujui')
        ->and((int) $permintaan->detail->first()->fresh()->jumlah_disetujui)->toBe(5);
});

test('admin cannot approve more than requested or approve without any positive quantity', function () {
    $item = buatInventarisPermintaan($this->komunitas, 'Paket makanan', 10);
    $penugasan = buatPenugasanUntukPermintaan($this->komunitas, $this->admin);
    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik($penugasan, [
        ['inventaris_id' => $item->id, 'jumlah_diminta' => 5],
    ]))->assertRedirect();
    $permintaan = PermintaanLogistik::with('detail')->firstOrFail();
    $detailId = $permintaan->detail->first()->id;

    $this->actingAs($this->admin)
        ->from(route('admin.permintaan-logistik.show', $permintaan))
        ->post(route('admin.permintaan-logistik.approve', $permintaan), ['jumlah_disetujui' => [$detailId => 6]])
        ->assertSessionHasErrors('permintaan');
    $this->post(route('admin.permintaan-logistik.approve', $permintaan), ['jumlah_disetujui' => [$detailId => 0]])
        ->assertSessionHasErrors('permintaan');

    expect($permintaan->fresh()->status)->toBe('diajukan');
});

test('admin can reject a request with a required reason and notify its community', function () {
    $item = buatInventarisPermintaan($this->komunitas, 'Selimut', 5);
    $penugasan = buatPenugasanUntukPermintaan($this->komunitas, $this->admin);
    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik($penugasan, [
        ['inventaris_id' => $item->id, 'jumlah_diminta' => 2],
    ]))->assertRedirect();
    $permintaan = PermintaanLogistik::firstOrFail();

    $this->actingAs($this->admin)
        ->from(route('admin.permintaan-logistik.show', $permintaan))
        ->post(route('admin.permintaan-logistik.reject', $permintaan), ['alasan' => ''])
        ->assertSessionHasErrors('alasan');

    $this->post(route('admin.permintaan-logistik.reject', $permintaan), ['alasan' => 'Stok sedang diprioritaskan untuk lokasi lain.'])
        ->assertRedirect();

    expect($permintaan->fresh()->status)->toBe('ditolak')
        ->and($permintaan->fresh()->alasan)->toBe('Stok sedang diprioritaskan untuk lokasi lain.');
    expect($this->user->unreadNotifications()->latest()->first()->data['pesan'])
        ->toContain('Stok sedang diprioritaskan untuk lokasi lain.');
    $this->assertDatabaseHas('notifications', [
        'notifiable_id' => $this->user->id,
        'notifiable_type' => User::class,
    ]);
});

test('distribution decreases stock once and records a linked outgoing movement', function () {
    $item = buatInventarisPermintaan($this->komunitas, 'Makanan siap saji', 10);
    $penugasan = buatPenugasanUntukPermintaan($this->komunitas, $this->admin);
    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik($penugasan, [
        ['inventaris_id' => $item->id, 'jumlah_diminta' => 6],
    ]))->assertRedirect();
    $permintaan = PermintaanLogistik::with('detail')->firstOrFail();
    $this->actingAs($this->admin)->post(route('admin.permintaan-logistik.approve', $permintaan), [
        'jumlah_disetujui' => [$permintaan->detail->first()->id => 4],
    ])->assertRedirect();

    $this->actingAs($this->user)
        ->get(route('komunitas.permintaan-logistik.distribusi.create', $permintaan))
        ->assertOk()
        ->assertSee('Tanggal persetujuan')
        ->assertSee('Titik laporan');
    $this->actingAs($this->user)
        ->post(route('komunitas.permintaan-logistik.distribusi.store', $permintaan), [
            'tujuan' => 'Posko Jalan Logistik',
            'tanggal' => now()->toDateString(),
            'items' => [$permintaan->detail->first()->id => 3],
        ])->assertSessionHasErrors("items.{$permintaan->detail->first()->id}");
    $this->post(route('komunitas.permintaan-logistik.distribusi.store', $permintaan), [
        'tujuan' => 'Posko Jalan Logistik',
        'tanggal' => now()->toDateString(),
        'items' => [$permintaan->detail->first()->id => 4],
    ])->assertRedirect();

    expect($permintaan->fresh()->status)->toBe('didistribusikan')
        ->and($item->fresh()->stok)->toBe(6);
    $this->get(route('komunitas.permintaan-logistik.show', $permintaan))
        ->assertOk()
        ->assertSee('Didistribusikan');
    $this->assertDatabaseHas('mutasi_stok', [
        'inventaris_id' => $item->id,
        'permintaan_logistik_id' => $permintaan->id,
        'jenis' => 'keluar',
        'jumlah' => 4,
        'keterangan' => 'Posko Jalan Logistik',
    ]);
    $this->assertDatabaseHas('distribusi_bantuan', [
        'permintaan_logistik_id' => $permintaan->id,
        'laporan_banjir_id' => $penugasan->laporan_banjir_id,
        'jumlah' => 4,
    ]);

    $this->from(route('komunitas.permintaan-logistik.show', $permintaan))
        ->post(route('komunitas.permintaan-logistik.distribusi.store', $permintaan), [
            'tujuan' => 'Posko Jalan Logistik',
            'tanggal' => now()->toDateString(),
            'items' => [$permintaan->detail->first()->id => 1],
        ])->assertSessionHasErrors('permintaan');
    expect($item->fresh()->stok)->toBe(6)
        ->and($permintaan->mutasiStok()->count())->toBe(1);
});

test('a different community cannot open or record distribution for the request', function () {
    $item = buatInventarisPermintaan($this->komunitas, 'Bantuan komunitas', 10);
    $penugasan = buatPenugasanUntukPermintaan($this->komunitas, $this->admin);
    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik($penugasan, [
        ['inventaris_id' => $item->id, 'jumlah_diminta' => 4],
    ]))->assertRedirect();
    $permintaan = PermintaanLogistik::with('detail')->firstOrFail();
    $this->actingAs($this->admin)->post(route('admin.permintaan-logistik.approve', $permintaan))->assertRedirect();

    $komunitasLain = User::where('email', 'komunitas.pasirkratonkramat@alir.test')->firstOrFail();
    $komunitasLain->update(['wajib_ganti_sandi' => false]);
    $this->actingAs($komunitasLain)
        ->get(route('komunitas.permintaan-logistik.distribusi.create', $permintaan))
        ->assertNotFound();
    $this->post(route('komunitas.permintaan-logistik.distribusi.store', $permintaan), [
        'tujuan' => 'Titik laporan',
        'tanggal' => now()->toDateString(),
        'items' => [$permintaan->detail->first()->id => 4],
    ])->assertNotFound();

    expect($item->fresh()->stok)->toBe(10)
        ->and($permintaan->fresh()->status)->toBe('disetujui');
});

test('distribution rolls back every stock movement when any requested item is unavailable', function () {
    $beras = buatInventarisPermintaan($this->komunitas, 'Beras', 5);
    $air = buatInventarisPermintaan($this->komunitas, 'Air mineral', 5);
    $penugasan = buatPenugasanUntukPermintaan($this->komunitas, $this->admin);
    $this->post(route('komunitas.permintaan-logistik.store'), dataPermintaanLogistik($penugasan, [
        ['inventaris_id' => $beras->id, 'jumlah_diminta' => 4],
        ['inventaris_id' => $air->id, 'jumlah_diminta' => 4],
    ]))->assertRedirect();
    $permintaan = PermintaanLogistik::with('detail')->firstOrFail();
    $this->actingAs($this->admin)->post(route('admin.permintaan-logistik.approve', $permintaan), [
        'jumlah_disetujui' => $permintaan->detail->mapWithKeys(fn (DetailPermintaan $detail) => [$detail->id => 4])->all(),
    ])->assertRedirect();
    $air->mutasiStok()->create([
        'jenis' => 'keluar',
        'jumlah' => 2,
        'keterangan' => 'Penggunaan mendesak',
        'tanggal' => now(),
    ]);

    $this->actingAs($this->user)
        ->from(route('komunitas.permintaan-logistik.show', $permintaan))
        ->post(route('komunitas.permintaan-logistik.distribusi.store', $permintaan), [
            'tujuan' => 'Titik laporan',
            'tanggal' => now()->toDateString(),
            'items' => $permintaan->detail->mapWithKeys(fn (DetailPermintaan $detail) => [$detail->id => 4])->all(),
        ])->assertSessionHasErrors('jumlah');

    expect($beras->fresh()->stok)->toBe(5)
        ->and($permintaan->fresh()->status)->toBe('disetujui')
        ->and($permintaan->mutasiStok()->count())->toBe(0)
        ->and($permintaan->distribusiBantuan()->count())->toBe(0);
    $this->assertDatabaseCount('mutasi_stok', 3);
});

test('community and admin cannot access the other role logistics pages', function () {
    $this->get(route('admin.permintaan-logistik.index'))->assertForbidden();

    $this->actingAs($this->admin)
        ->get(route('komunitas.permintaan-logistik.index'))
        ->assertForbidden();
});

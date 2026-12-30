<?php

use App\Enums\StatusLaporan;
use App\Exports\AlirReportExport;
use App\Models\AuditLog;
use App\Models\KomunitasRelawan;
use App\Models\LaporanBanjir;
use App\Models\MutasiStok;
use App\Models\Penugasan;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\ExportLaporanService;
use Database\Factories\LaporanBanjirFactory;
use Database\Seeders\KomunitasDefaultSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([WilayahSeeder::class, UserSeeder::class, KomunitasDefaultSeeder::class]);
    KomunitasRelawan::with('user')->get()->each(fn ($profil) => $profil->user->update(['wajib_ganti_sandi' => false]));
});

function buatLaporanEkspor(array $data = []): LaporanBanjir
{
    return LaporanBanjirFactory::new()->create($data);
}

function buatPenugasanEkspor(LaporanBanjir $laporan, KomunitasRelawan $komunitas, User $admin, string $stage = 'diterima'): Penugasan
{
    return Penugasan::create([
        'laporan_banjir_id' => $laporan->id,
        'komunitas_relawan_id' => $komunitas->id,
        'ditugaskan_oleh' => $admin->id,
        'stage' => $stage,
        'jumlah_personil_tugas' => 3,
    ]);
}

test('role ekspor dibatasi, unduhan xlsx mencatat audit dan header file', function () {
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
    $komunitas = KomunitasRelawan::firstOrFail();
    buatLaporanEkspor(['wilayah_id' => $komunitas->wilayah_id]);

    $this->get('/admin/ekspor-laporan?modul=laporan_banjir&format=xlsx')->assertRedirect('/login');
    $this->actingAs($komunitas->user)->get('/admin/ekspor-laporan?modul=laporan_banjir&format=xlsx')->assertForbidden();
    $this->actingAs($admin)->get('/komunitas/ekspor-laporan?modul=laporan_banjir&format=xlsx')->assertForbidden();

    $response = $this->actingAs($admin)->get('/admin/ekspor-laporan?modul=laporan_banjir&format=xlsx&wilayah_id='.$komunitas->wilayah_id);

    $response->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $response->assertHeaderContains('content-disposition', 'alir-laporan_banjir-'.now()->format('Ymd-Hi').'.xlsx');
    $audit = AuditLog::where('aksi', 'laporan.ekspor')->sole();
    expect($audit->deskripsi)->toContain('"format":"xlsx"', '"jumlah_baris":1', '"Wilayah":"1"');
});

test('ekspor laporan menerapkan filter status wilayah rentang tanggal dan keparahan', function () {
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
    $wilayah = Wilayah::firstOrFail();
    buatLaporanEkspor([
        'wilayah_id' => $wilayah->id, 'status' => 'terverifikasi', 'severity' => 'berat',
        'created_at' => '2026-04-10 09:00:00', 'updated_at' => '2026-04-10 09:00:00',
    ]);
    buatLaporanEkspor([
        'wilayah_id' => $wilayah->id, 'status' => 'menunggu_verifikasi', 'severity' => 'ringan',
        'created_at' => '2026-04-11 09:00:00', 'updated_at' => '2026-04-11 09:00:00',
    ]);

    Excel::fake();
    $this->actingAs($admin)->get('/admin/ekspor-laporan?modul=laporan_banjir&format=xlsx&wilayah_id='.$wilayah->id.'&status=terverifikasi&severity=berat&date_from=2026-04-10&date_to=2026-04-10')
        ->assertOk();

    $data = app(ExportLaporanService::class)->ringkasan('laporan_banjir', [
        'wilayah_id' => $wilayah->id, 'status' => 'terverifikasi', 'severity' => 'berat',
        'date_from' => '2026-04-10', 'date_to' => '2026-04-10',
    ], $admin);
    expect($data['baris'])->toBe(1)
        ->and($data['sheets']['Laporan Banjir'][0]['Status'])->toBe(StatusLaporan::Terverifikasi->label());
});

test('ekspor penugasan memakai tahap wilayah dan periode', function () {
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
    $profil = KomunitasRelawan::firstOrFail();
    $laporan = buatLaporanEkspor(['wilayah_id' => $profil->wilayah_id]);
    $penugasan = buatPenugasanEkspor($laporan, $profil, $admin, 'diterima');
    $penugasan->forceFill(['created_at' => '2026-04-10 09:00:00', 'updated_at' => '2026-04-10 09:00:00'])->save();

    Excel::fake();
    $this->actingAs($admin)->get('/admin/ekspor-laporan?modul=penugasan&format=xlsx&wilayah_id='.$profil->wilayah_id.'&status=diterima&date_from=2026-04-10&date_to=2026-04-10')
        ->assertOk();
    $data = app(ExportLaporanService::class)->ringkasan('penugasan', [
        'wilayah_id' => $profil->wilayah_id,
        'status' => 'diterima',
        'date_from' => '2026-04-10',
        'date_to' => '2026-04-10',
    ], $admin);
    expect($data['baris'])->toBe(1)
        ->and($data['sheets']['Penugasan Relawan'][0]['Tahap'])->toBe('Diterima');
});

test('komunitas ekspor hanya penugasannya dan tidak menerima identitas pelapor', function () {
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
    $profil = KomunitasRelawan::firstOrFail();
    $komunitasLain = KomunitasRelawan::whereKeyNot($profil->id)->firstOrFail();
    $laporanMilik = buatLaporanEkspor([
        'wilayah_id' => $profil->wilayah_id, 'nama_pelapor' => 'Rahasia A', 'nomor_wa_pelapor' => '081234567890',
    ]);
    $laporanLain = buatLaporanEkspor([
        'wilayah_id' => $komunitasLain->wilayah_id, 'nama_pelapor' => 'Rahasia B', 'nomor_wa_pelapor' => '089876543210',
    ]);
    buatPenugasanEkspor($laporanMilik, $profil, $admin);
    buatPenugasanEkspor($laporanLain, $komunitasLain, $admin);

    $this->actingAs($profil->user)
        ->get('/komunitas/ekspor-laporan?modul=laporan_banjir&format=pdf&wilayah_id='.$profil->wilayah_id)
        ->assertOk()->assertHeader('content-type', 'application/pdf');

    Excel::fake();
    $this->actingAs($profil->user)->get('/komunitas/ekspor-laporan?modul=laporan_banjir&format=xlsx&komunitas_id='.$komunitasLain->id)
        ->assertOk();
    $dataKomunitas = app(ExportLaporanService::class)->ringkasan('laporan_banjir', ['komunitas_id' => $komunitasLain->id], $profil->user);
    expect($dataKomunitas['baris'])->toBe(1)
        ->and($dataKomunitas['sheets']['Laporan Banjir'][0])->not->toHaveKey('Nama pelapor')
        ->and($dataKomunitas['sheets']['Laporan Banjir'][0])->not->toHaveKey('Nomor WA pelapor')
        ->and($dataKomunitas['sheets']['Laporan Banjir'][0]['Kode laporan'])->toBe($laporanMilik->kode_pelacakan);

    $dataAdmin = app(ExportLaporanService::class)->ringkasan('laporan_banjir', [], $admin);
    expect($dataAdmin['sheets']['Laporan Banjir'][0]['Nomor WA pelapor'])->toBe('0812-****-7890');
});

test('pdf valid, batas baris menolak pdf, data kosong gagal tanpa audit', function () {
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
    buatLaporanEkspor();
    $this->actingAs($admin)->get('/admin/ekspor-laporan?modul=laporan_banjir&format=pdf')
        ->assertOk()->assertHeader('content-type', 'application/pdf')
        ->assertHeaderContains('content-disposition', '.pdf');

    config(['alir.ekspor.baris_maks_pdf' => 0]);
    $this->from('/admin')->get('/admin/ekspor-laporan?modul=laporan_banjir&format=pdf')
        ->assertRedirect('/admin')->assertSessionHas('error', 'Jumlah data melebihi batas PDF. Gunakan Excel atau persempit filter.');
    config(['alir.ekspor.baris_maks_pdf' => 500]);
    $this->from('/admin')->get('/admin/ekspor-laporan?modul=penugasan&format=xlsx')
        ->assertRedirect('/admin')->assertSessionHas('error', 'Tidak ada data untuk filter yang dipilih.');
    expect(AuditLog::where('aksi', 'laporan.ekspor')->count())->toBe(1);
});

test('xlsx laporan memakai tabel berformat dengan filter dan header beku', function () {
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
    buatLaporanEkspor();
    $service = app(ExportLaporanService::class);
    $bytes = Excel::raw(new AlirReportExport(
        $service->lembarExcel('laporan_banjir', [], $admin),
        $service->labelModul('laporan_banjir'),
        [],
        $admin->name,
        now()->format('d-m-Y H:i'),
    ), Maatwebsite\Excel\Excel::XLSX);
    $path = tempnam(sys_get_temp_dir(), 'alir-xlsx-');
    file_put_contents($path, $bytes);

    try {
        $sheet = IOFactory::load($path)->getActiveSheet();
        $tables = $sheet->getTableCollection()->getArrayCopy();

        expect($tables)->toHaveCount(1)
            ->and($tables[0]->getRange())->toMatch('/^A5:[A-Z]+6$/')
            ->and($sheet->getFreezePane())->toBe('A6')
            ->and($sheet->getStyle('A5')->getFill()->getStartColor()->getRGB())->toBe('0F766E');
    } finally {
        @unlink($path);
    }
});

test('validasi modul format status dan urutan tanggal menolak input tidak sah', function () {
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
    $this->actingAs($admin)->from('/admin')->get('/admin/ekspor-laporan?modul=logistik&format=pdf&status=menunggu_verifikasi')
        ->assertRedirect('/admin')->assertSessionHasErrors('status');
    $this->get('/admin/ekspor-laporan?modul=tidak_sah&format=pdf')->assertRedirect('/admin')->assertSessionHasErrors('modul');
    $this->get('/admin/ekspor-laporan?modul=laporan_banjir&format=csv')->assertRedirect('/admin')->assertSessionHasErrors('format');
    $this->get('/admin/ekspor-laporan?modul=laporan_banjir&format=pdf&date_from=2026-04-12&date_to=2026-04-10')
        ->assertRedirect('/admin')->assertSessionHasErrors('date_to');
});

test('modul logistik mengekspor stok agregat dan distribusi berfilter tanggal', function () {
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
    $profil = KomunitasRelawan::firstOrFail();
    $inventaris = $profil->inventaris()->create([
        'nama_barang' => 'Air minum', 'kategori' => 'pangan', 'satuan' => 'dus', 'stok_minimum' => 10,
    ]);
    MutasiStok::create([
        'inventaris_id' => $inventaris->id, 'jenis' => 'masuk', 'jumlah' => 10,
        'tanggal' => '2026-04-01 09:00:00',
    ]);
    MutasiStok::create([
        'inventaris_id' => $inventaris->id, 'jenis' => 'masuk', 'jumlah' => 20,
        'tanggal' => '2026-04-10 09:00:00',
    ]);
    MutasiStok::create([
        'inventaris_id' => $inventaris->id, 'jenis' => 'keluar', 'jumlah' => 5,
        'tanggal' => '2026-04-11 09:00:00',
    ]);
    $profil->distribusiBantuan()->create([
        'item' => 'Air minum', 'jumlah' => 4, 'tanggal' => '2026-04-10',
    ]);

    $this->actingAs($admin)->get('/admin/ekspor-laporan?modul=logistik&format=xlsx&date_from=2026-04-10&date_to=2026-04-10')
        ->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    $data = app(ExportLaporanService::class)->ringkasan('logistik', [
        'date_from' => '2026-04-10', 'date_to' => '2026-04-10',
    ], $admin);
    expect($data['sheets']['Stok'][0]['Stok saat ini'])->toBe(30)
        ->and($data['sheets']['Distribusi'])->toHaveCount(1)
        ->and($data['sheets']['Distribusi'][0]['Jumlah'])->toBe(4);
});

test('limiter menolak permintaan ekspor berlebih per pengguna', function () {
    $admin = User::where('role', User::ROLE_ADMIN)->firstOrFail();
    buatLaporanEkspor();
    Excel::fake();
    config(['alir.ekspor.batas_per_menit' => 1]);
    RateLimiter::clear('ekspor|'.$admin->id);

    $this->actingAs($admin)->get('/admin/ekspor-laporan?modul=laporan_banjir&format=xlsx')->assertOk();
    $this->get('/admin/ekspor-laporan?modul=laporan_banjir&format=xlsx')->assertTooManyRequests();
});

<?php

use App\Enums\StatusLaporan;
use App\Models\AuditLog;
use App\Models\KabarWhatsapp;
use App\Models\KomunitasRelawan;
use App\Models\LaporanBanjir;
use App\Models\TemplateWhatsapp;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\KabarWhatsappService;
use App\Services\VerifikasiLaporanService;
use Database\Factories\LaporanBanjirFactory;
use Database\Seeders\KomunitasDefaultSeeder;
use Database\Seeders\TemplateWhatsappSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\WilayahSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([WilayahSeeder::class, UserSeeder::class, KomunitasDefaultSeeder::class, TemplateWhatsappSeeder::class]);
    KomunitasRelawan::with('user')->get()->each(fn ($profil) => $profil->user->update(['wajib_ganti_sandi' => false]));
});

function laporanUntukTesKabar(array $data = []): LaporanBanjir
{
    $wilayah = Wilayah::where('nama_kelurahan', 'Tirto')->firstOrFail();

    return LaporanBanjirFactory::new()->create(array_merge([
        'wilayah_id' => $wilayah->id,
        'kode_pelacakan' => 'ALR-KABAR1',
        'alamat_singkat' => 'Jalan Kabar, Tirto',
        'status' => 'menunggu_verifikasi',
        'nomor_wa_pelapor' => '081234567890',
        'setuju_dihubungi' => true,
    ], $data));
}

test('nomor internasional menerima format lokal dan internasional, menolak format lain', function () {
    $service = app(KabarWhatsappService::class);

    expect($service->nomorInternasional('081234567890'))->toBe('6281234567890')
        ->and($service->nomorInternasional('+6281234567890'))->toBe('6281234567890')
        ->and($service->nomorInternasional('6281234567890'))->toBe('6281234567890');

    expect(fn () => $service->nomorInternasional('0812-3456-7890'))->toThrow(DomainException::class)
        ->and(fn () => $service->nomorInternasional('12345678'))->toThrow(DomainException::class);
});

test('pesan memakai template status dan melaporkan template yang hilang', function () {
    $laporan = laporanUntukTesKabar(['status' => 'ditolak', 'alasan_tolak' => 'Bukti tidak cukup.']);
    $service = app(KabarWhatsappService::class);
    $hasil = $service->susunPesan($laporan);

    expect($hasil['template']->status_laporan)->toBe('ditolak')
        ->and($hasil['pesan'])->toContain($laporan->kode_pelacakan, $laporan->alamat_singkat, 'Bukti tidak cukup.');

    TemplateWhatsapp::where('status_laporan', 'ditolak')->delete();
    expect(fn () => $service->susunPesan($laporan->fresh()))
        ->toThrow(DomainException::class, 'Template kabar untuk status laporan ini belum tersedia.');
});

test('admin mencatat tautan terbuka lalu mengonfirmasi kabar terkirim secara terpisah', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $laporan = laporanUntukTesKabar();

    $respons = $this->actingAs($admin)->post(route('admin.kabar-whatsapp.kirim', $laporan), [
        'pesan' => "Status {$laporan->kode_pelacakan}: sudah diterima & siap.",
        'keterangan' => 'Pengecekan awal',
    ]);

    $respons->assertRedirect('https://wa.me/6281234567890?text='.rawurlencode("Status {$laporan->kode_pelacakan}: sudah diterima & siap."));
    $kabar = KabarWhatsapp::query()->firstOrFail();
    expect($kabar->status_laporan)->toBe('menunggu_verifikasi')
        ->and($kabar->nomor_tujuan)->toBe('6281234567890')
        ->and($kabar->dikirim_oleh)->toBe($admin->id)
        ->and($kabar->status_pengiriman)->toBe(KabarWhatsapp::STATUS_MENUNGGU_KONFIRMASI)
        ->and($kabar->dibuka_pada)->not->toBeNull()
        ->and($kabar->dikirim_pada)->toBeNull()
        ->and($laporan->fresh()->sudah_dikabari)->toBeFalse();

    $audit = AuditLog::query()->where('aksi', 'kabar_whatsapp.link_dibuka')->firstOrFail();
    expect($audit->deskripsi)->not->toContain('081234567890', '6281234567890');
    $this->get(route('admin.kabar-whatsapp.index', ['filter' => 'menunggu_konfirmasi']))
        ->assertOk()->assertSee($laporan->kode_pelacakan);
    $this->get(route('admin.kabar-whatsapp.index', ['filter' => 'belum_dikirim']))
        ->assertOk()->assertDontSee($laporan->kode_pelacakan);
    $this->get(route('admin.kabar-whatsapp.show', $laporan))
        ->assertOk()->assertSee('Konfirmasi Terkirim')->assertSee('Menunggu Konfirmasi');

    $this->post(route('admin.kabar-whatsapp.konfirmasi', $kabar))
        ->assertRedirect();
    expect($kabar->fresh()->status_pengiriman)->toBe(KabarWhatsapp::STATUS_TERKIRIM)
        ->and($kabar->fresh()->dikirim_pada)->not->toBeNull()
        ->and($laporan->fresh()->sudah_dikabari)->toBeTrue()
        ->and(AuditLog::query()->where('aksi', 'kabar_whatsapp.terkonfirmasi')->exists())->toBeTrue();
    $this->get(route('admin.kabar-whatsapp.index', ['filter' => 'terkirim']))
        ->assertOk()->assertSee($laporan->kode_pelacakan);
});

test('konfirmasi ditolak jika status laporan berubah setelah tautan dibuka', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $laporan = laporanUntukTesKabar();
    $hasil = app(KabarWhatsappService::class)->catatDanSiapkanTautan($laporan, $admin, 'Pesan kabar');
    $laporan->update(['status' => 'terverifikasi']);

    $this->actingAs($admin)->post(route('admin.kabar-whatsapp.konfirmasi', $hasil['kabar']))
        ->assertSessionHas('error', 'Status laporan berubah setelah tautan dibuka. Buat kabar baru untuk status terbaru.');
    expect($hasil['kabar']->fresh()->dikirim_pada)->toBeNull()
        ->and($laporan->fresh()->sudah_dikabari)->toBeFalse();
});

test('laporan tanpa persetujuan tidak dapat dikabari dan pesan di atas batas ditolak', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $laporan = laporanUntukTesKabar(['setuju_dihubungi' => false]);

    $this->actingAs($admin)->post(route('admin.kabar-whatsapp.kirim', $laporan), ['pesan' => 'Kabar status'])
        ->assertRedirect()->assertSessionHas('error', 'Pelapor tidak menyetujui untuk dihubungi melalui WhatsApp.');
    expect(KabarWhatsapp::count())->toBe(0)->and(AuditLog::where('aksi', 'kabar_whatsapp.link_dibuka')->count())->toBe(0);

    $laporan->update(['setuju_dihubungi' => true]);
    $this->post(route('admin.kabar-whatsapp.kirim', $laporan), ['pesan' => str_repeat('x', 1001)])
        ->assertSessionHasErrors('pesan');
    expect(KabarWhatsapp::count())->toBe(0);
});

test('daftar kabar menyamarkan nomor dan komunitas serta guest tidak dapat mengakses modul admin', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $komunitas = KomunitasRelawan::where('nama', 'Komunitas Relawan Tirto')->firstOrFail()->user;
    $laporan = laporanUntukTesKabar();

    $this->get(route('admin.kabar-whatsapp.index'))->assertRedirect(route('login'));
    $this->actingAs($komunitas)->get(route('admin.kabar-whatsapp.index'))->assertForbidden();
    $this->actingAs($komunitas)->get(route('admin.template-whatsapp.index'))->assertForbidden();

    $this->actingAs($admin)->get(route('admin.kabar-whatsapp.index'))
        ->assertOk()->assertSee('0812-****-7890')->assertDontSee('081234567890');
    $this->get(route('admin.kabar-whatsapp.show', $laporan))
        ->assertOk()->assertSee('0812-****-7890')->assertDontSee('081234567890');
});

test('antrean kabar memfilter status wilayah dan kode pelacakan bersama', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $tirto = Wilayah::where('nama_kelurahan', 'Tirto')->firstOrFail();
    $dega = Wilayah::where('nama_kelurahan', 'Degayu')->firstOrFail();
    $cocok = laporanUntukTesKabar(['kode_pelacakan' => 'ALR-FILTER1', 'wilayah_id' => $tirto->id]);
    laporanUntukTesKabar(['kode_pelacakan' => 'ALR-FILTER2', 'status' => 'terverifikasi', 'wilayah_id' => $tirto->id]);
    laporanUntukTesKabar(['kode_pelacakan' => 'ALR-FILTER3', 'wilayah_id' => $dega->id]);

    $this->actingAs($admin)->get(route('admin.kabar-whatsapp.index', [
        'filter' => 'belum_dikirim',
        'status' => 'menunggu_verifikasi',
        'wilayah_id' => $tirto->id,
        'q' => 'ALR-FILTER1',
    ]))->assertOk()->assertSee($cocok->kode_pelacakan)
        ->assertDontSee('ALR-FILTER2')->assertDontSee('ALR-FILTER3');
});

test('perubahan status mereset tanda kabar agar muncul lagi sebagai belum dikabari', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $laporan = laporanUntukTesKabar(['status' => 'menunggu_verifikasi', 'sudah_dikabari' => true]);

    app(VerifikasiLaporanService::class)->tandaiValid($laporan, $admin);

    expect($laporan->fresh()->sudah_dikabari)->toBeFalse()
        ->and($laporan->fresh()->status)->toBe('terverifikasi');
});

test('CRUD template memvalidasi status dan placeholder, serta menjaga riwayat saat template dihapus', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();
    $laporan = laporanUntukTesKabar();
    $hasilKabar = app(KabarWhatsappService::class)->catatDanSiapkanTautan(
        $laporan,
        $admin,
        'Kabar manual untuk uji hapus template.',
    );
    $template = $hasilKabar['kabar']->templateWhatsapp;

    $this->actingAs($admin)->post(route('admin.template-whatsapp.store'), [
        'judul' => 'Template duplikat',
        'status_laporan' => 'menunggu_verifikasi',
        'isi_pesan' => 'Halo {kode}',
    ])->assertSessionHasErrors('status_laporan');

    $this->post(route('admin.template-whatsapp.store'), [
        'judul' => 'Template asing',
        'status_laporan' => 'ditolak',
        'isi_pesan' => 'Halo {nama_pelapor}',
    ])->assertSessionHasErrors('isi_pesan');

    $this->put(route('admin.template-whatsapp.update', $template), [
        'judul' => 'Judul diperbarui',
        'status_laporan' => 'menunggu_verifikasi',
        'isi_pesan' => 'Laporan {kode} di {lokasi}. {keterangan}',
    ])->assertRedirect(route('admin.template-whatsapp.index'));
    expect($template->fresh()->status_laporan)->toBe('menunggu_verifikasi');

    $this->delete(route('admin.template-whatsapp.destroy', $template))
        ->assertRedirect(route('admin.template-whatsapp.index'));
    expect($hasilKabar['kabar']->fresh()->template_whatsapp_id)->toBeNull();
    expect(AuditLog::whereIn('aksi', ['template_whatsapp.buat', 'template_whatsapp.ubah', 'template_whatsapp.hapus'])->count())->toBe(2);
});

test('template memakai seluruh status dan berkas kosong tetap menampilkan pesan ramah', function () {
    $admin = User::where('email', 'admin@alir.test')->firstOrFail();

    expect(TemplateWhatsapp::query()->pluck('status_laporan')->sort()->values()->all())->toBe(collect(StatusLaporan::values())->sort()->values()->all());
    $this->actingAs($admin)->get(route('admin.kabar-whatsapp.index'))->assertOk();
    $this->get(route('admin.template-whatsapp.index'))->assertOk()->assertSee('Pratinjau contoh');
});

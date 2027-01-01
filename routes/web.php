<?php

use App\Http\Controllers\Admin\CariLaporanController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DokumentasiController as AdminDokumentasiController;
use App\Http\Controllers\Admin\DonasiController as AdminDonasiController;
use App\Http\Controllers\Admin\ExportLaporanController as AdminExportLaporanController;
use App\Http\Controllers\Admin\JadwalKesiapsiagaanController as AdminJadwalController;
use App\Http\Controllers\Admin\KabarWhatsappController;
use App\Http\Controllers\Admin\KomunitasController as AdminKomunitasController;
use App\Http\Controllers\Admin\KonfirmasiLapanganController as AdminKonfirmasiLapanganController;
use App\Http\Controllers\Admin\KontenEdukasiController as AdminKontenEdukasiController;
use App\Http\Controllers\Admin\InventarisController as AdminInventarisController;
use App\Http\Controllers\Admin\VerifikasiMutasiController as AdminVerifikasiMutasiController;
use App\Http\Controllers\Admin\PenugasanRelawanController as AdminPenugasanRelawanController;
use App\Http\Controllers\Admin\PermintaanLogistikController as AdminPermintaanLogistikController;
use App\Http\Controllers\Admin\PetaLaporanController;
use App\Http\Controllers\Admin\TemplateWhatsappController;
use App\Http\Controllers\Admin\VerifikasiLaporanController;
use App\Http\Controllers\Admin\WilayahController as AdminWilayahController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\ForcePasswordChangeController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisteredKomunitasController;
use App\Http\Controllers\Komunitas\DashboardController as KomunitasDashboardController;
use App\Http\Controllers\Komunitas\DokumentasiController as KomunitasDokumentasiController;
use App\Http\Controllers\Komunitas\ExportLaporanController as KomunitasExportLaporanController;
use App\Http\Controllers\Komunitas\InventarisController as KomunitasInventarisController;
use App\Http\Controllers\Komunitas\JadwalKesiapsiagaanController as KomunitasJadwalController;
use App\Http\Controllers\Komunitas\KonfirmasiLapanganController as KomunitasKonfirmasiLapanganController;
use App\Http\Controllers\Komunitas\PenugasanRelawanController as KomunitasPenugasanRelawanController;
use App\Http\Controllers\Komunitas\PermintaanLogistikController as KomunitasPermintaanLogistikController;
use App\Http\Controllers\Komunitas\PoskoController as KomunitasPoskoController;
use App\Http\Controllers\Komunitas\WishlistDonasiController as KomunitasWishlistDonasiController;
use App\Http\Controllers\LacakLaporanController;
use App\Http\Controllers\LaporanBanjirController;
use App\Http\Controllers\NotifikasiController;
use App\Http\Controllers\ProfilKomunitasController;
use App\Http\Controllers\Publik\CuacaController;
use App\Http\Controllers\Publik\DonasiController;
use App\Http\Controllers\Publik\EdukasiController;
use App\Http\Controllers\Publik\GaleriController;
use App\Http\Controllers\Publik\LandingController;
use App\Http\Controllers\Publik\MidtransWebhookController;
use App\Http\Controllers\Publik\PetaPublikController;
use App\Http\Controllers\Publik\TransparansiController;
use Illuminate\Support\Facades\Route;

// Halaman publik. Beranda + Peta Publik + Transparansi (F-09) & modal Lapor Banjir (F-02);
// Cuaca menggunakan BMKG API; Donasi frontend siap disambungkan ke payment gateway.
Route::get('/', LandingController::class)->name('landing');
Route::get('/transparansi', [TransparansiController::class, 'index'])->name('transparansi');
Route::get('/cuaca', [CuacaController::class, 'index'])->name('cuaca');
Route::get('/donasi', [DonasiController::class, 'index'])->name('donasi');
Route::post('/donasi', [DonasiController::class, 'store'])->middleware('throttle:30,1')->name('donasi.store');
Route::get('/donasi/wishlist/{wishlist}/gambar', [DonasiController::class, 'gambar'])->middleware('throttle:120,1')->name('donasi.wishlist.gambar');
Route::post('/webhook/midtrans', MidtransWebhookController::class)->name('midtrans.webhook');
Route::get('/edukasi', [EdukasiController::class, 'index'])->name('edukasi');
Route::get('/edukasi/{konten}', [EdukasiController::class, 'show'])->where('konten', '[a-z0-9\-]+')->name('edukasi.show');

// F-08 Galeri aksi relawan (PBI-023): hanya dokumentasi yang disetujui
Route::get('/galeri', [GaleriController::class, 'index'])->name('galeri');
Route::get('/galeri/{dokumentasi}/media', [GaleriController::class, 'media'])->middleware('throttle:120,1')->name('galeri.media');

// F-09 Peta Publik & Transparansi (NFR-12, NFR-13: endpoint publik ber-throttle & tanpa data pribadi)
Route::get('/peta/laporan', [PetaPublikController::class, 'laporan'])->middleware('throttle:60,1')->name('publik.peta.laporan');
Route::get('/peta/posko', [PetaPublikController::class, 'posko'])->middleware('throttle:60,1')->name('publik.peta.posko');

// F-02 Pelaporan Banjir publik tanpa login (NFR-02: CAPTCHA + rate limit)
Route::post('/lapor', [LaporanBanjirController::class, 'store'])->middleware('throttle:lapor-banjir')->name('lapor.store');
Route::post('/lapor/cek-lokasi', [LaporanBanjirController::class, 'cekLokasi'])->middleware('throttle:cek-lokasi')->name('lapor.cek-lokasi');
Route::get('/lapor/diterima', [LaporanBanjirController::class, 'diterima'])->name('lapor.diterima');

// Pelapor melacak progres laporan dengan kode ALR-XXXXXX (publik, dibatasi rate limit)
Route::get('/lacak', [LacakLaporanController::class, 'index'])->name('lacak.index');
Route::post('/lacak', [LacakLaporanController::class, 'cari'])->middleware('throttle:lacak-laporan')->name('lacak.cari');
Route::get('/lacak/{kode}', [LacakLaporanController::class, 'show'])->where('kode', '[A-Za-z0-9\-]{1,20}')
    ->middleware('throttle:lacak-laporan')->name('lacak.show');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store']);

    Route::get('/daftar', [RegisteredKomunitasController::class, 'create'])->name('register');
    Route::post('/daftar', [RegisteredKomunitasController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('register.store');
    Route::get('/daftar/terkirim', [RegisteredKomunitasController::class, 'sent'])->name('register.sent');

    Route::get('/lupa-sandi', [PasswordResetController::class, 'requestForm'])->name('password.request');
    Route::post('/lupa-sandi', [PasswordResetController::class, 'sendResetLink'])
        ->middleware('throttle:6,1')
        ->name('password.email');
    Route::get('/reset-sandi/{token}', [PasswordResetController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-sandi', [PasswordResetController::class, 'resetPassword'])
        ->middleware('throttle:6,1')
        ->name('password.update');
});

Route::get('/daftar/verifikasi-email/{id}/{hash}', [RegisteredKomunitasController::class, 'verifyEmail'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('register.verify-email');

Route::get('/daftar/perbaikan/{komunitas}', [RegisteredKomunitasController::class, 'editPerbaikan'])
    ->middleware('signed')
    ->name('register.perbaikan.edit');

Route::put('/daftar/perbaikan/{komunitas}', [RegisteredKomunitasController::class, 'updatePerbaikan'])
    ->middleware('signed')
    ->name('register.perbaikan.update');

Route::middleware(['auth', 'active'])->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/ganti-sandi', [ForcePasswordChangeController::class, 'edit'])->name('password.force.edit');
    Route::put('/ganti-sandi', [ForcePasswordChangeController::class, 'update'])->name('password.force.update');

    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1')
        ->name('verification.send');
});

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'active', 'password.changed', 'role:admin'])
    ->group(function () {
        Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::get('ekspor-laporan', AdminExportLaporanController::class)->middleware('throttle:ekspor-laporan')->name('ekspor.laporan');
        Route::get('notifikasi', [NotifikasiController::class, 'index'])->name('notifikasi.index');
        Route::patch('notifikasi/{notification}/baca', [NotifikasiController::class, 'baca'])->name('notifikasi.baca');
        Route::post('notifikasi/baca-semua', [NotifikasiController::class, 'bacaSemua'])->name('notifikasi.baca-semua');
        Route::get('kabar-whatsapp', [KabarWhatsappController::class, 'index'])->name('kabar-whatsapp.index');
        Route::get('kabar-whatsapp/{laporan}', [KabarWhatsappController::class, 'show'])->name('kabar-whatsapp.show');
        Route::post('kabar-whatsapp/{laporan}', [KabarWhatsappController::class, 'kirim'])->middleware('throttle:30,1')->name('kabar-whatsapp.kirim');
        Route::post('kabar-whatsapp/log/{kabar}/konfirmasi', [KabarWhatsappController::class, 'konfirmasi'])->middleware('throttle:30,1')->name('kabar-whatsapp.konfirmasi');
        Route::resource('template-whatsapp', TemplateWhatsappController::class)
            ->parameters(['template-whatsapp' => 'templateWhatsapp'])
            ->except(['show']);

        // F-02 & F-03 Pelaporan dan Pemetaan Titik Banjir
        Route::get('laporan/cari', CariLaporanController::class)->name('laporan.cari');
        Route::get('peta-laporan', [PetaLaporanController::class, 'index'])->name('peta-laporan.index');
        Route::get('peta-laporan/data', [PetaLaporanController::class, 'data'])->middleware('throttle:60,1')->name('peta-laporan.data');
        Route::get('peta-laporan/{laporan}/sekitar', [PetaLaporanController::class, 'sekitar'])->middleware('throttle:60,1')->name('peta-laporan.sekitar');
        Route::get('laporan/{laporan}/foto/{foto}', [PetaLaporanController::class, 'foto'])->scopeBindings()->name('laporan.foto');
        Route::get('peta-laporan/{laporan}/konfirmasi/{konfirmasi}', [AdminKonfirmasiLapanganController::class, 'foto'])
            ->scopeBindings()->middleware('throttle:60,1')->name('konfirmasi.foto');

        Route::resource('wilayah', AdminWilayahController::class)->except(['show']);
        Route::patch('wilayah/{wilayah}/status', [AdminWilayahController::class, 'toggleStatus'])->name('wilayah.toggle-status');

        Route::resource('komunitas', AdminKomunitasController::class)
            ->parameters(['komunitas' => 'komunitas'])
            ->except(['show']);
        Route::patch('komunitas/{komunitas}/status', [AdminKomunitasController::class, 'toggleStatus'])->name('komunitas.toggle-status');
        Route::get('komunitas/{komunitas}/dokumen', [AdminKomunitasController::class, 'dokumen'])->name('komunitas.dokumen');
        Route::post('komunitas/{komunitas}/setujui', [AdminKomunitasController::class, 'setujui'])->name('komunitas.setujui');
        Route::post('komunitas/{komunitas}/tolak', [AdminKomunitasController::class, 'tolak'])->name('komunitas.tolak');

        Route::get('komunitas/{komunitas}/profil', [ProfilKomunitasController::class, 'editAdmin'])->name('profil.edit');
        Route::put('komunitas/{komunitas}/profil', [ProfilKomunitasController::class, 'updateAdmin'])->name('profil.update');

        Route::resource('jadwal-kesiapsiagaan', AdminJadwalController::class)
            ->names('jadwal')
            ->parameters(['jadwal-kesiapsiagaan' => 'jadwal'])
            ->except(['show']);

        // F-08 Moderasi dokumentasi (PBI-022) dan konten edukasi (PBI-024)
        Route::get('dokumentasi', [AdminDokumentasiController::class, 'index'])->name('dokumentasi.index');
        Route::get('dokumentasi/{dokumentasi}/media', [AdminDokumentasiController::class, 'media'])->name('dokumentasi.media');
        Route::post('dokumentasi/{dokumentasi}/setujui', [AdminDokumentasiController::class, 'setujui'])->name('dokumentasi.setujui');
        Route::post('dokumentasi/{dokumentasi}/tolak', [AdminDokumentasiController::class, 'tolak'])->name('dokumentasi.tolak');

        Route::resource('edukasi', AdminKontenEdukasiController::class)
            ->parameters(['edukasi' => 'konten'])
            ->except(['show']);
        Route::patch('edukasi/{konten}/status', [AdminKontenEdukasiController::class, 'status'])->name('edukasi.status');
        // F-04 Verifikasi Laporan (PBI-010, PBI-011, PBI-012)
        Route::get('laporan/verifikasi', [VerifikasiLaporanController::class, 'index'])->name('laporan.verifikasi.index');
        Route::get('laporan/verifikasi/{laporan}', [VerifikasiLaporanController::class, 'show'])->name('laporan.verifikasi.show');
        Route::post('laporan/{laporan}/valid', [VerifikasiLaporanController::class, 'valid'])->middleware('throttle:30,1')->name('laporan.valid');
        Route::post('laporan/{laporan}/tolak', [VerifikasiLaporanController::class, 'tidakValid'])->middleware('throttle:30,1')->name('laporan.tolak');
        Route::post('laporan/{laporan}/duplikat', [VerifikasiLaporanController::class, 'duplikat'])->middleware('throttle:30,1')->name('laporan.duplikat');

        // F-05 Rekomendasi dan penugasan relawan
        Route::get('penugasan-relawan', [AdminPenugasanRelawanController::class, 'index'])->name('penugasan.index');
        Route::post('laporan/{laporan}/penugasan', [AdminPenugasanRelawanController::class, 'store'])->name('penugasan.store');
        Route::get('penugasan/{penugasan}', [AdminPenugasanRelawanController::class, 'show'])->name('penugasan.show');
        Route::patch('penugasan/{penugasan}', [AdminPenugasanRelawanController::class, 'update'])->name('penugasan.update');
        Route::delete('penugasan/{penugasan}', [AdminPenugasanRelawanController::class, 'destroy'])->name('penugasan.destroy');
        Route::post('penugasan/{penugasan}/batalkan', [AdminPenugasanRelawanController::class, 'batalkan'])->name('penugasan.batalkan');
        Route::post('penugasan/{penugasan}/alihkan', [AdminPenugasanRelawanController::class, 'alihkan'])->name('penugasan.alihkan');

        // F-06 PBI-018: peninjauan dan keputusan permintaan logistik
        Route::get('pemantauan-inventaris', [AdminInventarisController::class, 'index'])
            ->name('inventaris.index');
        Route::get('pemantauan-inventaris/{inventaris}', [AdminInventarisController::class, 'show'])
            ->whereNumber('inventaris')->name('inventaris.show');
        Route::get('verifikasi-mutasi', [AdminVerifikasiMutasiController::class, 'index'])
            ->name('verifikasi-mutasi.index');
        Route::get('verifikasi-mutasi/riwayat', [AdminVerifikasiMutasiController::class, 'riwayat'])
            ->name('verifikasi-mutasi.riwayat');
        Route::get('verifikasi-mutasi/{mutasi}', [AdminVerifikasiMutasiController::class, 'show'])
            ->whereNumber('mutasi')->name('verifikasi-mutasi.show');
        Route::post('verifikasi-mutasi/{mutasi}/konfirmasi', [AdminVerifikasiMutasiController::class, 'konfirmasi'])
            ->whereNumber('mutasi')->name('verifikasi-mutasi.konfirmasi');
        Route::post('verifikasi-mutasi/{mutasi}/tolak', [AdminVerifikasiMutasiController::class, 'tolak'])
            ->whereNumber('mutasi')->name('verifikasi-mutasi.tolak');
        Route::get('permintaan-logistik', [AdminPermintaanLogistikController::class, 'index'])->name('permintaan-logistik.index');
        Route::get('permintaan-logistik/{permintaan}', [AdminPermintaanLogistikController::class, 'show'])
            ->whereNumber('permintaan')->name('permintaan-logistik.show');
        Route::post('permintaan-logistik/{permintaan}/setujui', [AdminPermintaanLogistikController::class, 'approve'])
            ->whereNumber('permintaan')->name('permintaan-logistik.approve');
        Route::post('permintaan-logistik/{permintaan}/tolak', [AdminPermintaanLogistikController::class, 'reject'])
            ->whereNumber('permintaan')->name('permintaan-logistik.reject');

        // F-07 PBI-021: verifikasi donasi dan alokasi donasi umum
        Route::get('donasi', [AdminDonasiController::class, 'index'])->name('donasi.index');
        Route::post('donasi/{transaksi}/alokasi', [AdminDonasiController::class, 'alokasi'])
            ->whereNumber('transaksi')->name('donasi.alokasi');
    });

Route::prefix('komunitas')
    ->name('komunitas.')
    ->middleware(['auth', 'active', 'verified', 'password.changed', 'role:komunitas_relawan'])
    ->group(function () {
        Route::get('/', [KomunitasDashboardController::class, 'index'])->name('dashboard');
        Route::get('ekspor-laporan', KomunitasExportLaporanController::class)->middleware('throttle:ekspor-laporan')->name('ekspor.laporan');
        Route::get('notifikasi', [NotifikasiController::class, 'index'])->name('notifikasi.index');
        Route::patch('notifikasi/{notification}/baca', [NotifikasiController::class, 'baca'])->name('notifikasi.baca');
        Route::post('notifikasi/baca-semua', [NotifikasiController::class, 'bacaSemua'])->name('notifikasi.baca-semua');

        Route::get('konfirmasi-lapangan', [KomunitasKonfirmasiLapanganController::class, 'index'])->name('konfirmasi.index');
        Route::get('konfirmasi-lapangan/{laporan}', [KomunitasKonfirmasiLapanganController::class, 'show'])->name('konfirmasi.show');
        Route::post('konfirmasi-lapangan/{laporan}', [KomunitasKonfirmasiLapanganController::class, 'store'])
            ->middleware('throttle:10,1')->name('konfirmasi.store');
        Route::get('konfirmasi-lapangan/{laporan}/foto/{foto}', [KomunitasKonfirmasiLapanganController::class, 'fotoLaporan'])
            ->scopeBindings()->name('konfirmasi.foto-laporan');

        // F-05 Penugasan yang diterima komunitas
        Route::get('penugasan', [KomunitasPenugasanRelawanController::class, 'index'])->name('penugasan.index');
        Route::get('penugasan/{penugasan}', [KomunitasPenugasanRelawanController::class, 'show'])->name('penugasan.show');
        Route::post('penugasan/{penugasan}/respon', [KomunitasPenugasanRelawanController::class, 'respon'])
            ->name('penugasan.respon');
        Route::patch('penugasan/{penugasan}/progres', [KomunitasPenugasanRelawanController::class, 'progres'])
            ->name('penugasan.progres');

        // F-06 PBI-016 Inventaris dan mutasi stok komunitas
        Route::get('inventaris/{inventaris}/mutasi/{jenis}', [KomunitasInventarisController::class, 'formMutasi'])
            ->whereIn('jenis', ['masuk', 'keluar'])->name('inventaris.mutasi.form');
        Route::post('inventaris/{inventaris}/mutasi/{jenis}', [KomunitasInventarisController::class, 'storeMutasi'])
            ->whereIn('jenis', ['masuk', 'keluar'])->name('inventaris.mutasi.store');
        Route::resource('inventaris', KomunitasInventarisController::class);

        // F-06 PBI-017/018: pengajuan, pembatalan, dan pencatatan distribusi
        Route::get('permintaan-logistik', [KomunitasPermintaanLogistikController::class, 'index'])->name('permintaan-logistik.index');
        Route::get('permintaan-logistik/ajukan', [KomunitasPermintaanLogistikController::class, 'create'])->name('permintaan-logistik.create');
        Route::post('permintaan-logistik', [KomunitasPermintaanLogistikController::class, 'store'])->name('permintaan-logistik.store');
        Route::get('permintaan-logistik/{permintaan}/edit', [KomunitasPermintaanLogistikController::class, 'edit'])
            ->whereNumber('permintaan')->name('permintaan-logistik.edit');
        Route::put('permintaan-logistik/{permintaan}', [KomunitasPermintaanLogistikController::class, 'update'])
            ->whereNumber('permintaan')->name('permintaan-logistik.update');
        Route::patch('permintaan-logistik/{permintaan}/ajukan', [KomunitasPermintaanLogistikController::class, 'submit'])
            ->whereNumber('permintaan')->name('permintaan-logistik.submit');
        Route::patch('permintaan-logistik/{permintaan}/kembalikan-ke-draft', [KomunitasPermintaanLogistikController::class, 'revertToDraft'])
            ->whereNumber('permintaan')->name('permintaan-logistik.revert-to-draft');
        Route::get('permintaan-logistik/{permintaan}/distribusi', [KomunitasPermintaanLogistikController::class, 'createDistribution'])
            ->whereNumber('permintaan')->name('permintaan-logistik.distribusi.create');
        Route::post('permintaan-logistik/{permintaan}/distribusi', [KomunitasPermintaanLogistikController::class, 'storeDistribution'])
            ->whereNumber('permintaan')->name('permintaan-logistik.distribusi.store');
        Route::patch('permintaan-logistik/{permintaan}/batalkan', [KomunitasPermintaanLogistikController::class, 'cancel'])
            ->whereNumber('permintaan')->name('permintaan-logistik.cancel');
        Route::get('permintaan-logistik/{permintaan}', [KomunitasPermintaanLogistikController::class, 'show'])
            ->whereNumber('permintaan')->name('permintaan-logistik.show');

        Route::get('profil/{komunitas?}', [ProfilKomunitasController::class, 'editKomunitas'])->name('profil.edit');
        Route::put('profil/{komunitas?}', [ProfilKomunitasController::class, 'updateKomunitas'])->name('profil.update');

        // F-09 (PBI-9.2): CRUD posko & persetujuan tampil publik
        Route::resource('posko', KomunitasPoskoController::class)->except(['show']);
        Route::patch('posko-izin-publik', [KomunitasPoskoController::class, 'toggleIzinPublik'])->name('posko.izin-publik');

        Route::get('jadwal-kesiapsiagaan', [KomunitasJadwalController::class, 'index'])->name('jadwal.index');

        // F-08 Dokumentasi aksi (PBI-022)
        Route::get('dokumentasi', [KomunitasDokumentasiController::class, 'index'])->name('dokumentasi.index');
        Route::get('dokumentasi/unggah', [KomunitasDokumentasiController::class, 'create'])->name('dokumentasi.create');
        Route::post('dokumentasi', [KomunitasDokumentasiController::class, 'store'])->middleware('throttle:10,1')->name('dokumentasi.store');
        Route::get('dokumentasi/{dokumentasi}/media', [KomunitasDokumentasiController::class, 'media'])->name('dokumentasi.media');
        Route::get('dokumentasi/{dokumentasi}/perbaiki', [KomunitasDokumentasiController::class, 'edit'])->name('dokumentasi.edit');
        Route::put('dokumentasi/{dokumentasi}', [KomunitasDokumentasiController::class, 'update'])->middleware('throttle:10,1')->name('dokumentasi.update');
        Route::delete('dokumentasi/{dokumentasi}', [KomunitasDokumentasiController::class, 'destroy'])->middleware('throttle:20,1')->name('dokumentasi.destroy');

        // F-07 Wishlist kebutuhan dan realisasi pembelian (PBI-019)
        Route::resource('wishlist', KomunitasWishlistDonasiController::class);
        Route::patch('wishlist/{wishlist}/tutup', [KomunitasWishlistDonasiController::class, 'tutup'])->name('wishlist.tutup');
        Route::get('wishlist/{wishlist}/gambar', [KomunitasWishlistDonasiController::class, 'gambar'])->name('wishlist.gambar');
        Route::post('wishlist/{wishlist}/realisasi', [KomunitasWishlistDonasiController::class, 'catatRealisasi'])->name('wishlist.realisasi.store');
        Route::get('wishlist/{wishlist}/realisasi/{realisasi}/nota', [KomunitasWishlistDonasiController::class, 'notaRealisasi'])
            ->name('wishlist.realisasi.nota');
    });

# Pembaruan Cuaca dan Rob BMKG

Halaman `/cuaca` mengambil cuaca darat melalui `BmkgCuacaService` dan pasang surut
pelabuhan XK018 (PPN Pekalongan) serta peringatan banjir pesisir melalui
`BmkgMaritimService`. Halaman beranda memakai layanan yang sama.

## Sumber data

Endpoint mengikuti [dokumentasi resmi BMKG Maritim](https://maritim.bmkg.go.id/apidoc):

- Pelabuhan: `https://dataweb.bmkg.go.id/maritim/fisp/multi-api/pelabuhan/XK018.json`
- Rob: `https://dataweb.bmkg.go.id/maritim/fisp/api/warning/banjirrob/banjirrob_combine.json`

Permintaan dilakukan dari server, menggunakan `Accept: application/json` dan
identitas aplikasi `User-Agent: ALIR/1.0`. Tidak membutuhkan token autentikasi.
Pada pemeriksaan 15 Desember 2026, User-Agent bawaan Guzzle mendapat HTTP 403
dengan halaman tantangan HTML; identitas ALIR mendapat HTTP 200 JSON di kedua
endpoint. Hindari menonaktifkan verifikasi sertifikat TLS untuk menangani error.

## Menjalankan pembaruan

Pembaruan manual:

```powershell
php artisan alir:perbarui-cuaca
```

Jadwal terdaftar pada pukul **06.15 dan 18.15 WIB**, dengan pencegahan eksekusi
bersamaan. Pada pengembangan lokal, jalankan di terminal tersendiri:

```powershell
php artisan schedule:work
```

`php artisan serve` sendiri tidak menjalankan scheduler. Pada server, jalankan
`php artisan schedule:run` setiap menit melalui cron atau Windows Task Scheduler,
dengan direktori kerja proyek. Periksa jadwal dengan `php artisan schedule:list`.
Saat cache kosong, permintaan halaman juga mencoba mengambil data langsung.

## Cache dan tanggal prakiraan

- Cache normal mengikuti `ALIR_CUACA_CACHE_MENIT`, default 180 menit.
- Cadangan terakhir disimpan permanen. Saat gagal, percobaan ulang dibatasi
  dengan cache 10 menit agar setiap pengunjung tidak menunggu API yang sama.
- Setiap pembacaan cache memeriksa ulang tanggal dalam WIB. Hari lampau dan
  slot per jam yang seluruh periodenya sudah berakhir tidak ditampilkan sebagai
  prakiraan terkini. Kalender tetap dapat digunakan saat grafik per jam kosong.
- Peringatan hanya disebut aktif jika masa berlakunya mencakup hari ini dan
  wilayahnya tercantum untuk tanggal tersebut. Peringatan mendatang tetap
  ditampilkan pada tanggal kalender yang sesuai; peringatan kedaluwarsa ditandai.
- Tampilan menyebut rentang data yang benar-benar tersedia serta waktu pengambilan
  cadangan. Kalender kosong tidak menjanjikan bahwa tanggal akan otomatis terisi
  sebelum pembaruan BMKG berhasil.

Jika pembaruan gagal, periksa entri `BMKG Maritim` di `storage/logs/laravel.log`
untuk status HTTP atau error koneksi. Menghapus seluruh cache tidak memulihkan
akses API. Tidak perlu menghapus cadangan atau mereset database.

## Validasi perubahan

Pengujian otomatis memakai HTTP palsu dan database pengujian yang terpisah:

```powershell
php artisan test tests/Unit/BmkgMaritimKesegaranTest.php tests/Unit/Fitur9PublikUnitTest.php tests/Feature/Fitur9PublikTest.php
npm run build
```

Perubahan tampilan terbatas pada label tanggal dan keadaan data kosong atau
kedaluwarsa. Aset, warna, grafik, susunan kartu, serta animasi mengikuti mockup
dan implementasi yang sudah ada. Kalender tetap tampil saat data terkini kosong.

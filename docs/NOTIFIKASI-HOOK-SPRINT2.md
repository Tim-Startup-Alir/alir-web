# Hook notifikasi Sprint 2

Semua notifikasi aplikasi memakai kanal database. PBI-030 tidak mengirim email dan tidak mengintegrasikan gateway WhatsApp.

## Logistik

- Setelah permintaan dibuat dengan status `diajukan` dan transaksi penyimpanan berhasil, panggil `app(NotifikasiService::class)->permintaanLogistikDiajukan($permintaan)`.
- Setelah admin menyetujui, menyetujui sebagian, atau menolak permintaan dan transaksi berhasil, panggil `permintaanLogistikDiproses($permintaan)` agar komunitas pemilik menerima notifikasi.

## Donasi

- Setelah callback pembayaran memvalidasi status pembayaran `berhasil` dan transaksi pembayaran tersimpan, panggil `app(NotifikasiService::class)->donasiBerhasil($transaksi)`.
- Service memberi tahu admin aktif dan komunitas pemilik wishlist. Pemanggil tetap bertanggung jawab memastikan callback pembayaran terverifikasi dan pemrosesan idempoten.

## Penugasan dan kabar pelapor

- `PenugasanRelawanService::responKomunitas()` mengirim notifikasi admin setelah transaksi terima/tolak berhasil.
- `PenugasanRelawanService::perbaruiProgresKomunitas()` mengirim notifikasi admin setelah transisi progres berhasil.
- `KabarWhatsappService` hanya menyiapkan log, audit, dan tautan `wa.me` setelah admin mengirim form. Admin mengirim pesan secara manual di WhatsApp.

<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\KomunitasRelawan;
use App\Models\RealisasiPembelian;
use App\Models\User;
use App\Models\WishlistDonasi;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class WishlistDonasiService
{
    /**
     * Memposting wishlist kebutuhan baru milik komunitas.
     *
     * @param  array<string, mixed>  $data
     */
    public function buat(KomunitasRelawan $komunitas, array $data, ?UploadedFile $gambar, User $pelaku): WishlistDonasi
    {
        $hargaSatuan = (int) $data['harga_satuan'];
        $targetJumlah = (int) $data['target_jumlah'];
        if ($hargaSatuan <= 0 || $targetJumlah <= 0 || ($hargaSatuan * $targetJumlah) <= 0) {
            throw new DomainException('Target dana harus lebih dari nol.');
        }

        $gambarPath = $this->simpanGambar($gambar, 'wishlist-donasi');

        try {
            $wishlist = DB::transaction(function () use ($komunitas, $data, $hargaSatuan, $targetJumlah, $gambarPath, $pelaku): WishlistDonasi {
                $item = $komunitas->wishlistDonasi()->create([
                    'nama_barang' => trim((string) $data['nama_barang']),
                    'gambar_path' => $gambarPath,
                    'urgensi' => $data['urgensi'],
                    'harga_satuan' => $hargaSatuan,
                    'target_jumlah' => $targetJumlah,
                    'satuan' => trim((string) $data['satuan']),
                    'kategori' => $data['kategori'],
                    'status' => 'aktif',
                    'tenggat' => $data['tenggat'],
                ]);

                AuditLog::catat(
                    'wishlist.buat',
                    $item,
                    "Komunitas {$komunitas->nama} memposting wishlist \"{$item->nama_barang}\" (target Rp ".number_format($item->target_dana, 0, ',', '.').')',
                    $pelaku
                );

                return $item;
            });
        } catch (Throwable $e) {
            $this->hapusFile($gambarPath);
            throw $e;
        }

        $this->bersihkanCachePublik();

        return $wishlist;
    }

    /**
     * Memperbarui wishlist yang belum ditutup.
     *
     * @param  array<string, mixed>  $data
     */
    public function ubah(WishlistDonasi $wishlist, array $data, ?UploadedFile $gambar, User $pelaku): WishlistDonasi
    {
        $hargaSatuan = (int) $data['harga_satuan'];
        $targetJumlah = (int) $data['target_jumlah'];
        if ($hargaSatuan <= 0 || $targetJumlah <= 0 || ($hargaSatuan * $targetJumlah) <= 0) {
            throw new DomainException('Target dana harus lebih dari nol.');
        }

        $gambarBaru = $this->simpanGambar($gambar, 'wishlist-donasi');

        try {
            [$hasil, $gambarLama] = DB::transaction(function () use ($wishlist, $data, $hargaSatuan, $targetJumlah, $gambarBaru, $pelaku): array {
                $terkunci = WishlistDonasi::query()->lockForUpdate()->findOrFail($wishlist->getKey());
                if ($terkunci->status === 'ditutup') {
                    throw new DomainException('Wishlist yang sudah ditutup tidak dapat diubah.');
                }

                $lama = $gambarBaru !== null ? $terkunci->gambar_path : null;

                $atribut = [
                    'nama_barang' => trim((string) $data['nama_barang']),
                    'urgensi' => $data['urgensi'],
                    'harga_satuan' => $hargaSatuan,
                    'target_jumlah' => $targetJumlah,
                    'satuan' => trim((string) $data['satuan']),
                    'kategori' => $data['kategori'],
                    'tenggat' => $data['tenggat'],
                ];
                if ($gambarBaru !== null) {
                    $atribut['gambar_path'] = $gambarBaru;
                }

                $terkunci->update($atribut);

                AuditLog::catat(
                    'wishlist.ubah',
                    $terkunci,
                    "Memperbarui wishlist \"{$terkunci->nama_barang}\" (target Rp ".number_format($terkunci->target_dana, 0, ',', '.').')',
                    $pelaku
                );

                return [$terkunci->fresh(), $lama];
            });
        } catch (Throwable $e) {
            $this->hapusFile($gambarBaru);
            throw $e;
        }

        $this->hapusFile($gambarLama);
        $this->bersihkanCachePublik();

        return $hasil;
    }

    /**
     * Menutup wishlist agar tidak menerima donasi baru (pengganti hapus bila sudah menerima donasi).
     */
    public function tutup(WishlistDonasi $wishlist, User $pelaku): WishlistDonasi
    {
        $hasil = DB::transaction(function () use ($wishlist, $pelaku): WishlistDonasi {
            $terkunci = WishlistDonasi::query()->lockForUpdate()->findOrFail($wishlist->getKey());
            if ($terkunci->status === 'ditutup') {
                throw new DomainException('Wishlist ini sudah ditutup.');
            }

            $terkunci->update(['status' => 'ditutup']);

            AuditLog::catat(
                'wishlist.tutup',
                $terkunci,
                "Menutup wishlist \"{$terkunci->nama_barang}\"",
                $pelaku
            );

            return $terkunci->fresh();
        });

        $this->bersihkanCachePublik();

        return $hasil;
    }

    /**
     * Menghapus wishlist yang belum menerima donasi dan belum memiliki realisasi pembelian.
     */
    public function hapus(WishlistDonasi $wishlist, User $pelaku): void
    {
        try {
            $gambarPath = DB::transaction(function () use ($wishlist, $pelaku): ?string {
                $terkunci = WishlistDonasi::query()->lockForUpdate()->findOrFail($wishlist->getKey());

                if ($terkunci->transaksiDonasi()->where('status_pembayaran', 'berhasil')->exists()) {
                    throw new DomainException('Wishlist yang sudah menerima donasi tidak dapat dihapus, hanya dapat ditutup.');
                }

                if ($terkunci->transaksiDonasi()->exists() || $terkunci->alokasiDonasi()->exists() || $terkunci->realisasiPembelian()->exists()) {
                    throw new DomainException('Wishlist yang sudah memiliki transaksi, alokasi, atau realisasi pembelian tidak dapat dihapus, hanya dapat ditutup.');
                }

                $nama = $terkunci->nama_barang;
                $path = $terkunci->gambar_path;
                AuditLog::catat('wishlist.hapus', $terkunci, "Menghapus wishlist \"{$nama}\"", $pelaku);
                $terkunci->delete();

                return $path;
            });
        } catch (QueryException) {
            throw new DomainException('Wishlist tidak dapat dihapus karena masih memiliki riwayat transaksi terkait. Tutup wishlist sebagai gantinya.');
        }

        $this->hapusFile($gambarPath);
        $this->bersihkanCachePublik();
    }

    /**
     * Mencatat realisasi pembelian beserta foto nota/barang. Total pembelian tidak boleh melebihi dana terkumpul.
     *
     * @param  array<string, mixed>  $data
     */
    public function catatRealisasi(WishlistDonasi $wishlist, array $data, UploadedFile $fotoNota, User $pelaku): RealisasiPembelian
    {
        $jumlah = (int) $data['jumlah'];
        $hargaSatuan = (int) $data['harga_satuan'];
        if ($jumlah <= 0 || $hargaSatuan <= 0) {
            throw new DomainException('Jumlah dan harga pembelian harus lebih dari nol.');
        }

        $notaPath = $this->simpanGambar($fotoNota, 'realisasi-pembelian');
        if ($notaPath === null) {
            throw new DomainException('Foto nota atau barang gagal disimpan. Silakan coba lagi.');
        }

        try {
            $realisasi = DB::transaction(function () use ($wishlist, $data, $jumlah, $hargaSatuan, $notaPath, $pelaku): RealisasiPembelian {
                $terkunci = WishlistDonasi::query()->lockForUpdate()->findOrFail($wishlist->getKey());

                $danaTerkumpul = $terkunci->hitungDanaTerkumpul();

                $danaTerpakai = (int) $terkunci->realisasiPembelian()
                    ->sum(DB::raw('jumlah * harga_satuan'));

                $sisaDana = max(0, $danaTerkumpul - $danaTerpakai);
                $totalPembelian = $jumlah * $hargaSatuan;

                if ($danaTerkumpul <= 0 || ($danaTerpakai + $totalPembelian) > $danaTerkumpul) {
                    $labelTotal = 'Rp '.number_format($totalPembelian, 0, ',', '.');
                    $labelSisa = 'Rp '.number_format($sisaDana, 0, ',', '.');
                    $labelTerkumpul = 'Rp '.number_format($danaTerkumpul, 0, ',', '.');

                    throw new DomainException(
                        "Total pembelian ({$labelTotal}) melebihi sisa dana terkumpul ({$labelSisa} dari total donasi {$labelTerkumpul})."
                    );
                }

                $item = $terkunci->realisasiPembelian()->create([
                    'nama_barang' => trim((string) $data['nama_barang']),
                    'jumlah' => $jumlah,
                    'harga_satuan' => $hargaSatuan,
                    'vendor' => filled($data['vendor'] ?? null) ? trim((string) $data['vendor']) : null,
                    'nomor_invoice' => filled($data['nomor_invoice'] ?? null) ? trim((string) $data['nomor_invoice']) : null,
                    'tanggal' => $data['tanggal'],
                    'foto_nota_path' => $notaPath,
                ]);

                AuditLog::catat(
                    'realisasi_pembelian.catat',
                    $item,
                    "Mencatat realisasi pembelian \"{$item->nama_barang}\" ({$jumlah} x Rp ".number_format($hargaSatuan, 0, ',', '.').") untuk wishlist \"{$terkunci->nama_barang}\"",
                    $pelaku
                );

                return $item;
            });
        } catch (Throwable $e) {
            $this->hapusFile($notaPath);
            throw $e;
        }

        $this->bersihkanCachePublik();

        return $realisasi;
    }

    private function simpanGambar(?UploadedFile $berkas, string $folder): ?string
    {
        if ($berkas === null) {
            return null;
        }

        $path = $berkas->store($folder, 'local');
        if (! is_string($path) || $path === '') {
            throw new DomainException('Berkas gambar gagal disimpan. Silakan coba lagi.');
        }

        return $path;
    }

    private function hapusFile(?string $path): void
    {
        if (filled($path)) {
            Storage::disk('local')->delete($path);
        }
    }

    private function bersihkanCachePublik(): void
    {
        Cache::forget(StatistikPublikService::CACHE_KEY);
        Cache::forget(TransparansiService::CACHE_KEY_RINGKASAN);
    }
}

<?php

namespace App\Services;

use App\Models\AlokasiDonasi;
use App\Models\AuditLog;
use App\Models\TransaksiDonasi;
use App\Models\User;
use App\Models\WishlistDonasi;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AlokasiDonasiService
{
    /**
     * Mengalokasikan donasi umum yang sudah berhasil ke satu wishlist oleh Tim Startup ALIR.
     * Total alokasi dari satu transaksi tidak boleh melebihi nominal donasi tersebut.
     */
    public function alokasikan(
        TransaksiDonasi $transaksi,
        WishlistDonasi $wishlist,
        int $nominal,
        ?string $catatan,
        User $admin
    ): AlokasiDonasi {
        if ($nominal <= 0) {
            throw new DomainException('Nominal alokasi harus lebih dari nol.');
        }

        $alokasi = DB::transaction(function () use ($transaksi, $wishlist, $nominal, $catatan, $admin): AlokasiDonasi {
            $trxTerkunci = TransaksiDonasi::query()->lockForUpdate()->findOrFail($transaksi->getKey());
            $wlTerkunci = WishlistDonasi::query()->lockForUpdate()->findOrFail($wishlist->getKey());

            if ($trxTerkunci->wishlist_donasi_id !== null) {
                throw new DomainException('Donasi wishlist sudah dialokasikan secara otomatis dan tidak dapat dialokasikan ulang.');
            }

            if ($trxTerkunci->status_pembayaran !== 'berhasil') {
                throw new DomainException('Hanya donasi umum yang berstatus Berhasil yang dapat dialokasikan.');
            }

            if ($wlTerkunci->status === 'ditutup') {
                throw new DomainException('Wishlist tujuan sudah ditutup dan tidak dapat menerima alokasi baru.');
            }

            $sudahDialokasikan = (int) AlokasiDonasi::query()
                ->where('transaksi_donasi_id', $trxTerkunci->id)
                ->sum('nominal');

            $sisaAlokasi = max(0, (int) $trxTerkunci->nominal - $sudahDialokasikan);
            if ($nominal > $sisaAlokasi) {
                $labelDiminta = 'Rp '.number_format($nominal, 0, ',', '.');
                $labelSisa = 'Rp '.number_format($sisaAlokasi, 0, ',', '.');
                $labelTotal = 'Rp '.number_format((int) $trxTerkunci->nominal, 0, ',', '.');

                throw new DomainException(
                    "Total alokasi melebihi nominal donasi. Diminta {$labelDiminta}, sisa yang belum dialokasikan {$labelSisa} dari total {$labelTotal}."
                );
            }

            $item = AlokasiDonasi::create([
                'transaksi_donasi_id' => $trxTerkunci->id,
                'wishlist_donasi_id' => $wlTerkunci->id,
                'dialokasikan_oleh' => $admin->id,
                'nominal' => $nominal,
                'otomatis' => false,
                'catatan' => filled($catatan) ? trim($catatan) : null,
            ]);

            $danaTerkumpul = $wlTerkunci->hitungDanaTerkumpul();
            if ($wlTerkunci->status === 'aktif' && $danaTerkumpul >= $wlTerkunci->target_dana) {
                $wlTerkunci->update(['status' => 'terpenuhi']);
            }

            AuditLog::catat(
                'donasi.alokasi',
                $item,
                "Mengalokasikan Rp ".number_format($nominal, 0, ',', '.')." dari donasi {$trxTerkunci->order_id} ke wishlist \"{$wlTerkunci->nama_barang}\"",
                $admin
            );

            return $item->load(['transaksiDonasi', 'wishlistDonasi']);
        });

        Cache::forget(StatistikPublikService::CACHE_KEY);
        Cache::forget(TransparansiService::CACHE_KEY_RINGKASAN);

        return $alokasi;
    }
}

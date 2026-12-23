<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\TransaksiDonasi;
use App\Models\WishlistDonasi;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DonasiService
{
    public function __construct(private readonly MidtransSnapService $midtrans) {}

    /**
     * Membuat transaksi donasi berstatus 'pending' (Menunggu Pembayaran) lalu meminta Snap Token Midtrans.
     *
     * @param  array<string, mixed>  $data
     * @return array{transaksi: TransaksiDonasi, snap_token: string, redirect_url: ?string}
     */
    public function buatTransaksi(array $data): array
    {
        $nominalMinimum = (int) config('alir.donasi.nominal_minimum', 10000);
        $nominal = (int) $data['nominal'];
        if ($nominal < $nominalMinimum) {
            $labelMin = 'Rp '.number_format($nominalMinimum, 0, ',', '.');
            throw new DomainException("Nominal donasi minimal {$labelMin}.");
        }

        $jenis = (string) ($data['jenis_donasi'] ?? 'umum');
        $anonim = (bool) ($data['anonim'] ?? false);
        $nama = $anonim ? null : trim((string) ($data['nama'] ?? ''));

        if (! $anonim && $nama === '') {
            throw new DomainException('Nama donatur wajib diisi atau pilih opsi anonim.');
        }

        return DB::transaction(function () use ($jenis, $data, $nominal, $anonim, $nama): array {
            $wishlist = null;
            if ($jenis === 'wishlist') {
                $wishlistId = (int) ($data['wishlist_donasi_id'] ?? 0);
                $wishlist = WishlistDonasi::query()->lockForUpdate()->find($wishlistId);

                if (! $wishlist) {
                    throw new DomainException('Wishlist yang dipilih tidak ditemukan.');
                }

                if ($wishlist->status !== 'aktif') {
                    throw new DomainException('Wishlist ini sudah ditutup atau terpenuhi dan tidak menerima donasi baru.');
                }
            }

            $transaksi = TransaksiDonasi::create([
                'wishlist_donasi_id' => $wishlist?->id,
                'order_id' => $this->buatOrderId(),
                'nama' => $nama,
                'nominal' => $nominal,
                'anonim' => $anonim,
                'status_pembayaran' => 'pending',
            ]);

            $snap = $this->midtrans->buatSnapToken($transaksi, $wishlist);
            $transaksi->update(['snap_token' => $snap['token']]);

            $tujuan = $wishlist ? "wishlist \"{$wishlist->nama_barang}\"" : 'donasi umum';
            AuditLog::catat(
                'donasi.buat',
                $transaksi,
                "Inisiasi donasi {$transaksi->order_id} sebesar Rp ".number_format($nominal, 0, ',', '.')." untuk {$tujuan} ({$transaksi->namaTampil()})",
                sistem: true
            );

            return [
                'transaksi' => $transaksi->fresh('wishlistDonasi'),
                'snap_token' => $snap['token'],
                'redirect_url' => $snap['redirect_url'],
            ];
        });
    }

    private function buatOrderId(): string
    {
        for ($i = 0; $i < 10; $i++) {
            $kode = 'ALR-DON-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
            if (! TransaksiDonasi::where('order_id', $kode)->exists()) {
                return $kode;
            }
        }

        throw new DomainException('Gagal membuat nomor order donasi unik. Silakan coba lagi.');
    }
}

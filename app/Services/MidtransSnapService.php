<?php

namespace App\Services;

use App\Models\TransaksiDonasi;
use App\Models\WishlistDonasi;
use DomainException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class MidtransSnapService
{
    /**
     * Membuat Snap Token Midtrans (mode sandbox secara default) untuk satu transaksi donasi.
     *
     * @return array{token: string, redirect_url: ?string}
     */
    public function buatSnapToken(TransaksiDonasi $transaksi, ?WishlistDonasi $wishlist = null): array
    {
        $serverKey = (string) config('services.midtrans.server_key');
        if (blank($serverKey)) {
            throw new DomainException('Midtrans Server Key belum dikonfigurasi pada environment aplikasi.');
        }

        $isProduction = (bool) config('services.midtrans.is_production', false);
        $snapApiUrl = $isProduction
            ? 'https://app.midtrans.com/snap/v1/transactions'
            : (string) config('services.midtrans.snap_api_url', 'https://app.sandbox.midtrans.com/snap/v1/transactions');

        $namaItem = $wishlist
            ? 'Donasi: '.$wishlist->nama_barang
            : 'Donasi Umum ALIR';

        $payload = [
            'transaction_details' => [
                'order_id' => $transaksi->order_id,
                'gross_amount' => (int) $transaksi->nominal,
            ],
            'item_details' => [
                [
                    'id' => $wishlist ? 'WL-'.$wishlist->id : 'DONASI-UMUM',
                    'price' => (int) $transaksi->nominal,
                    'quantity' => 1,
                    'name' => Str::limit($namaItem, 50, ''),
                ],
            ],
            'customer_details' => [
                'first_name' => Str::limit($transaksi->namaTampil(), 50, ''),
            ],
        ];

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->asJson()
                ->timeout(10)
                ->post($snapApiUrl, $payload);
        } catch (Throwable $e) {
            Log::warning('Gagal menghubungi Midtrans Snap API', [
                'order_id' => $transaksi->order_id,
                'error' => $e->getMessage(),
            ]);

            throw new DomainException('Layanan pembayaran Midtrans sedang tidak dapat dihubungi. Coba beberapa saat lagi.');
        }

        $token = $response->json('token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            Log::warning('Midtrans Snap API mengembalikan respons gagal', [
                'order_id' => $transaksi->order_id,
                'status' => $response->status(),
                'body' => $response->json(),
            ]);

            throw new DomainException('Gagal membuat sesi pembayaran Midtrans Snap.');
        }

        $redirectUrl = $response->json('redirect_url');

        return [
            'token' => $token,
            'redirect_url' => is_string($redirectUrl) ? $redirectUrl : null,
        ];
    }
}

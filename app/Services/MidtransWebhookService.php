<?php

namespace App\Services;

use App\Models\AlokasiDonasi;
use App\Models\AuditLog;
use App\Models\TransaksiDonasi;
use App\Models\WishlistDonasi;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class MidtransWebhookService
{
    /**
     * Memverifikasi signature SHA-512 Midtrans: order_id + status_code + gross_amount + server_key.
     *
     * @param  array<string, mixed>  $payload
     */
    public function signatureValid(array $payload): bool
    {
        $serverKey = (string) config('services.midtrans.server_key');
        $orderId = (string) ($payload['order_id'] ?? '');
        $statusCode = (string) ($payload['status_code'] ?? '');
        $grossAmount = (string) ($payload['gross_amount'] ?? '');
        $signatureKey = (string) ($payload['signature_key'] ?? '');

        if ($serverKey === '' || $orderId === '' || $statusCode === '' || $grossAmount === '' || $signatureKey === '') {
            return false;
        }

        $expected = hash('sha512', $orderId.$statusCode.$grossAmount.$serverKey);

        return hash_equals($expected, $signatureKey);
    }

    /**
     * Memproses notifikasi webhook Midtrans dalam satu transaksi basis data.
     *
     * @param  array<string, mixed>  $payload
     * @return array{ok: bool, http_status: int, pesan: string, status_pembayaran?: string}
     */
    public function proses(array $payload, ?string $ip = null): array
    {
        $orderId = (string) ($payload['order_id'] ?? '');

        if (! $this->signatureValid($payload)) {
            Log::warning('Webhook Midtrans ditolak: signature tidak valid', [
                'order_id' => $orderId,
                'status_code' => $payload['status_code'] ?? null,
                'transaction_status' => $payload['transaction_status'] ?? null,
                'ip' => $ip,
            ]);

            $subjek = $orderId !== '' ? TransaksiDonasi::where('order_id', $orderId)->first() : null;
            AuditLog::catat(
                'donasi.webhook_tidak_valid',
                $subjek,
                "Notifikasi Midtrans dengan signature tidak valid diabaikan (order_id: ".($orderId ?: '-').", IP: ".($ip ?: '-').')',
                sistem: true
            );

            return [
                'ok' => false,
                'http_status' => 403,
                'pesan' => 'Signature notifikasi tidak valid.',
            ];
        }

        $hasil = DB::transaction(function () use ($payload, $orderId): array {
            $transaksi = TransaksiDonasi::query()
                ->where('order_id', $orderId)
                ->lockForUpdate()
                ->first();

            if (! $transaksi) {
                Log::warning('Webhook Midtrans diabaikan: order_id tidak ditemukan', ['order_id' => $orderId]);

                return [
                    'ok' => false,
                    'http_status' => 404,
                    'pesan' => 'Transaksi donasi tidak ditemukan.',
                ];
            }

            $grossAmount = (int) round((float) ($payload['gross_amount'] ?? 0));
            if ($grossAmount !== (int) $transaksi->nominal) {
                Log::warning('Webhook Midtrans diabaikan: nominal tidak cocok', [
                    'order_id' => $orderId,
                    'gross_amount' => $payload['gross_amount'] ?? null,
                    'nominal_transaksi' => $transaksi->nominal,
                ]);

                AuditLog::catat(
                    'donasi.webhook_nominal_tidak_cocok',
                    $transaksi,
                    "Webhook {$orderId} ditolak karena gross_amount ({$grossAmount}) tidak cocok dengan nominal ({$transaksi->nominal}).",
                    sistem: true
                );

                return [
                    'ok' => false,
                    'http_status' => 422,
                    'pesan' => 'Nominal notifikasi tidak sesuai dengan transaksi.',
                ];
            }

            $statusBaru = $this->petakanStatus(
                (string) ($payload['transaction_status'] ?? ''),
                isset($payload['fraud_status']) ? (string) $payload['fraud_status'] : null
            );

            $statusLama = $transaksi->status_pembayaran;
            $metode = filled($payload['payment_type'] ?? null)
                ? (string) $payload['payment_type']
                : $transaksi->metode_pembayaran;

            $waktuBayar = $transaksi->waktu_bayar;
            if ($statusBaru === 'berhasil' && $waktuBayar === null) {
                $waktuBayar = $this->parseWaktuBayar($payload['settlement_time'] ?? $payload['transaction_time'] ?? null);
            }

            $transaksi->update([
                'status_pembayaran' => $statusBaru,
                'metode_pembayaran' => $metode,
                'waktu_bayar' => $waktuBayar,
            ]);

            if ($statusBaru === 'berhasil' && $transaksi->wishlist_donasi_id !== null) {
                $this->alokasikanOtomatisWishlist($transaksi);
            }

            AuditLog::catat(
                'donasi.webhook',
                $transaksi,
                "Webhook Midtrans {$transaksi->order_id}: status {$statusLama} -> {$statusBaru}",
                sistem: true
            );

            return [
                'ok' => true,
                'http_status' => 200,
                'pesan' => 'Notifikasi webhook berhasil diproses.',
                'status_pembayaran' => $statusBaru,
            ];
        });

        if ($hasil['ok']) {
            Cache::forget(StatistikPublikService::CACHE_KEY);
            Cache::forget(TransparansiService::CACHE_KEY_RINGKASAN);
        }

        return $hasil;
    }

    private function alokasikanOtomatisWishlist(TransaksiDonasi $transaksi): void
    {
        $wishlist = WishlistDonasi::query()
            ->lockForUpdate()
            ->find($transaksi->wishlist_donasi_id);

        if (! $wishlist) {
            return;
        }

        $sudahDialokasikan = AlokasiDonasi::query()
            ->where('transaksi_donasi_id', $transaksi->id)
            ->exists();

        if (! $sudahDialokasikan) {
            AlokasiDonasi::create([
                'transaksi_donasi_id' => $transaksi->id,
                'wishlist_donasi_id' => $wishlist->id,
                'dialokasikan_oleh' => null,
                'nominal' => $transaksi->nominal,
                'otomatis' => true,
                'catatan' => 'Alokasi otomatis dari donasi wishlist.',
            ]);
        }

        $danaTerkumpul = $wishlist->hitungDanaTerkumpul();
        if ($wishlist->status === 'aktif' && $danaTerkumpul >= $wishlist->target_dana) {
            $wishlist->update(['status' => 'terpenuhi']);
        }
    }

    private function petakanStatus(string $transactionStatus, ?string $fraudStatus): string
    {
        $status = strtolower(trim($transactionStatus));
        $fraud = $fraudStatus !== null ? strtolower(trim($fraudStatus)) : null;

        return match ($status) {
            'capture' => match ($fraud) {
                'deny' => 'gagal',
                'challenge' => 'pending',
                default => 'berhasil',
            },
            'settlement' => 'berhasil',
            'deny', 'cancel', 'failure' => 'gagal',
            'expire' => 'kedaluwarsa',
            default => 'pending',
        };
    }

    private function parseWaktuBayar(mixed $raw): Carbon
    {
        if (is_string($raw) && trim($raw) !== '') {
            try {
                return Carbon::parse($raw, 'Asia/Jakarta');
            } catch (Throwable) {
                // fallback ke waktu saat ini
            }
        }

        return now();
    }
}

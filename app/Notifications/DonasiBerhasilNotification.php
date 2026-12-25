<?php

namespace App\Notifications;

use App\Models\TransaksiDonasi;
use Illuminate\Notifications\Notification;

class DonasiBerhasilNotification extends Notification
{
    public function __construct(public readonly TransaksiDonasi $transaksi) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'transaksi_donasi_id' => $this->transaksi->id,
            'pesan' => "Donasi untuk {$this->transaksi->wishlistDonasi?->nama_barang} berhasil diterima.",
            'url' => route('komunitas.dashboard'),
        ];
    }
}

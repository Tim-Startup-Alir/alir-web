<?php

namespace App\Services;

use App\Models\PermintaanLogistik;
use App\Models\TransaksiDonasi;
use App\Models\User;
use App\Notifications\DonasiBerhasilNotification;
use App\Notifications\PermintaanLogistikNotification;
use Illuminate\Support\Facades\Notification;

class NotifikasiService
{
    public function permintaanLogistikDiajukan(PermintaanLogistik $permintaan): void
    {
        if ($permintaan->status !== 'diajukan') {
            return;
        }

        $admins = User::query()->where('role', User::ROLE_ADMIN)->where('is_active', true)->get();
        Notification::send($admins, new PermintaanLogistikNotification($permintaan->loadMissing('komunitasRelawan'), 'diajukan'));
    }

    public function permintaanLogistikDiproses(PermintaanLogistik $permintaan): void
    {
        if (! in_array($permintaan->status, ['disetujui', 'disetujui_sebagian', 'ditolak', 'didistribusikan'], true)) {
            return;
        }

        $user = $permintaan->loadMissing('komunitasRelawan.user')->komunitasRelawan?->user;

        if ($user) {
            $user->notify(new PermintaanLogistikNotification($permintaan, 'diproses'));
        }
    }

    public function donasiBerhasil(TransaksiDonasi $transaksi): void
    {
        if ($transaksi->status_pembayaran !== 'berhasil') {
            return;
        }

        $transaksi->loadMissing('wishlistDonasi.komunitasRelawan.user');
        $penerima = User::query()->where('role', User::ROLE_ADMIN)->where('is_active', true)->get();
        $komunitas = $transaksi->wishlistDonasi?->komunitasRelawan?->user;

        if ($komunitas) {
            $penerima->push($komunitas);
        }

        Notification::send($penerima->unique('id'), new DonasiBerhasilNotification($transaksi));
    }
}

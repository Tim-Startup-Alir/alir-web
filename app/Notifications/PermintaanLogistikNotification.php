<?php

namespace App\Notifications;

use App\Models\PermintaanLogistik;
use Illuminate\Notifications\Notification;

class PermintaanLogistikNotification extends Notification
{
    public function __construct(
        public readonly PermintaanLogistik $permintaan,
        public readonly string $peristiwa,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $nama = $this->permintaan->komunitasRelawan?->nama ?? 'Komunitas';
        $pesan = $this->peristiwa === 'diajukan'
            ? "{$nama} mengajukan permintaan logistik #{$this->permintaan->id}."
            : "Permintaan logistik #{$this->permintaan->id} {$this->permintaan->status}.";

        return [
            'permintaan_logistik_id' => $this->permintaan->id,
            'peristiwa' => $this->peristiwa,
            'pesan' => $pesan,
            'url' => $this->peristiwa === 'diajukan' ? route('admin.dashboard') : route('komunitas.dashboard'),
        ];
    }
}

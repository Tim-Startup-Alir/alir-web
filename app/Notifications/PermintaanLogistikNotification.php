<?php

namespace App\Notifications;

use App\Models\PermintaanLogistik;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PermintaanLogistikNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly PermintaanLogistik $permintaan,
        public readonly string $acara,
        public readonly ?string $pesan = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $nama = $this->permintaan->komunitasRelawan?->nama ?? 'Komunitas';
        $pesan = $this->pesan ?? ($this->acara === 'diajukan'
            ? "{$nama} mengajukan permintaan logistik #{$this->permintaan->id}."
            : "Permintaan logistik #{$this->permintaan->id} {$this->permintaan->status}.");
        $url = in_array($this->acara, ['diajukan', 'ditarik', 'dibatalkan'], true)
            ? route('admin.permintaan-logistik.show', $this->permintaan)
            : route('komunitas.permintaan-logistik.show', $this->permintaan);

        return [
            'permintaan_id' => $this->permintaan->id,
            'permintaan_logistik_id' => $this->permintaan->id,
            'kode_permintaan' => $this->permintaan->kode_permintaan,
            'acara' => $this->acara,
            'peristiwa' => $this->acara,
            'pesan' => $pesan,
            'url' => $url,
        ];
    }
}

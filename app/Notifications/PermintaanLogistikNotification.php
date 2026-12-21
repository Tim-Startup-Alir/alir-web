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
        public readonly string $pesan
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $url = in_array($this->acara, ['diajukan', 'ditarik', 'dibatalkan'], true)
            ? route('admin.permintaan-logistik.show', $this->permintaan)
            : route('komunitas.permintaan-logistik.show', $this->permintaan);

        return [
            'permintaan_id' => $this->permintaan->id,
            'kode_permintaan' => $this->permintaan->kode_permintaan,
            'acara' => $this->acara,
            'pesan' => $this->pesan,
            'url' => $url,
        ];
    }
}

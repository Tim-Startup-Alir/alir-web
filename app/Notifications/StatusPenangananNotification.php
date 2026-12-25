<?php

namespace App\Notifications;

use App\Models\Penugasan;
use Illuminate\Notifications\Notification;

class StatusPenangananNotification extends Notification
{
    public function __construct(public readonly Penugasan $penugasan) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $laporan = $this->penugasan->laporanBanjir;
        $label = str_replace('_', ' ', $this->penugasan->stage);

        return [
            'penugasan_id' => $this->penugasan->id,
            'laporan_banjir_id' => $laporan?->id,
            'pesan' => "Progres laporan {$laporan?->kode_pelacakan} diperbarui menjadi {$label}.",
            'url' => route('admin.penugasan.show', $this->penugasan),
        ];
    }
}

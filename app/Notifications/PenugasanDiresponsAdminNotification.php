<?php

namespace App\Notifications;

use App\Models\Penugasan;
use Illuminate\Notifications\Notification;

class PenugasanDiresponsAdminNotification extends Notification
{
    public function __construct(public readonly Penugasan $penugasan) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $laporan = $this->penugasan->laporanBanjir;
        $komunitas = $this->penugasan->komunitasRelawan;
        $aksi = $this->penugasan->stage === 'ditolak' ? 'menolak' : 'menerima';

        return [
            'penugasan_id' => $this->penugasan->id,
            'laporan_banjir_id' => $laporan?->id,
            'pesan' => "Komunitas {$komunitas?->nama} {$aksi} penugasan laporan {$laporan?->kode_pelacakan}.",
            'url' => route('admin.penugasan.show', $this->penugasan),
        ];
    }
}

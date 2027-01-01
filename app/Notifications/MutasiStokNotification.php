<?php

namespace App\Notifications;

use App\Models\MutasiStok;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class MutasiStokNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly MutasiStok $mutasi,
        public readonly string $acara,
        public readonly ?string $pesan = null,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $namaKomunitas = $this->mutasi->inventaris?->komunitasRelawan?->nama ?? 'Komunitas';
        $url = $notifiable->isAdmin()
            ? route('admin.verifikasi-mutasi.show', $this->mutasi)
            : route('komunitas.inventaris.show', $this->mutasi->inventaris);

        return [
            'mutasi_id' => $this->mutasi->id,
            'inventaris_id' => $this->mutasi->inventaris_id,
            'acara' => $this->acara,
            'peristiwa' => $this->acara,
            'pesan' => $this->pesan ?? "{$namaKomunitas} mencatat mutasi stok {$this->mutasi->jenis}.",
            'url' => $url,
        ];
    }
}

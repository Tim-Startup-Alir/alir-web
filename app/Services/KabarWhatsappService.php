<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\KabarWhatsapp;
use App\Models\LaporanBanjir;
use App\Models\TemplateWhatsapp;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class KabarWhatsappService
{
    public function nomorInternasional(string $nomor): string
    {
        $nomor = trim($nomor);

        if (! preg_match('/^\+?[0-9]{9,15}$/', $nomor)) {
            throw new DomainException('Nomor WhatsApp harus berisi 9 sampai 15 digit.');
        }

        $nomor = ltrim($nomor, '+');

        return str_starts_with($nomor, '08') ? '62'.substr($nomor, 1) : $nomor;
    }

    /** @return array{template: TemplateWhatsapp, pesan: string} */
    public function susunPesan(LaporanBanjir $laporan, ?string $keterangan = null): array
    {
        $template = TemplateWhatsapp::query()
            ->where('status_laporan', $laporan->status)
            ->first();

        if (! $template) {
            throw new DomainException('Template kabar untuk status laporan ini belum tersedia.');
        }

        return [
            'template' => $template,
            'pesan' => $template->susunPesan($laporan, $keterangan),
        ];
    }

    /** @return array{kabar: KabarWhatsapp, url: string} */
    public function catatDanSiapkanTautan(LaporanBanjir $laporan, User $admin, string $pesan): array
    {
        if (mb_strlen($pesan) > 1000) {
            throw new DomainException('Pesan kabar maksimal 1000 karakter.');
        }

        $hasil = DB::transaction(function () use ($laporan, $admin, $pesan): array {
            $terkunci = LaporanBanjir::query()->lockForUpdate()->findOrFail($laporan->id);

            if (! $terkunci->setuju_dihubungi) {
                throw new DomainException('Pelapor tidak menyetujui untuk dihubungi melalui WhatsApp.');
            }

            $template = TemplateWhatsapp::query()
                ->where('status_laporan', $terkunci->status)
                ->first();

            if (! $template) {
                throw new DomainException('Template kabar untuk status laporan ini belum tersedia.');
            }

            $nomor = $this->nomorInternasional((string) $terkunci->nomor_wa_pelapor);
            $kabar = KabarWhatsapp::query()
                ->where('laporan_banjir_id', $terkunci->id)
                ->where('status_laporan', $terkunci->status)
                ->where('status_pengiriman', KabarWhatsapp::STATUS_MENUNGGU_KONFIRMASI)
                ->lockForUpdate()
                ->first() ?? new KabarWhatsapp;
            $kabar->fill([
                'laporan_banjir_id' => $terkunci->id,
                'template_whatsapp_id' => $template->id,
                'dikirim_oleh' => $admin->id,
                'status_laporan' => $terkunci->status,
                'nomor_tujuan' => $nomor,
                'pesan' => $pesan,
                'status_pengiriman' => KabarWhatsapp::STATUS_MENUNGGU_KONFIRMASI,
                'dibuka_pada' => now(),
                'dikirim_pada' => null,
            ])->save();

            AuditLog::catat(
                'kabar_whatsapp.link_dibuka',
                $terkunci,
                "Tautan WhatsApp laporan {$terkunci->kode_pelacakan} dibuka untuk status {$terkunci->status}; log #{$kabar->id}.",
                $admin,
            );

            return [
                'kabar' => $kabar,
                'url' => 'https://wa.me/'.$nomor.'?text='.rawurlencode($pesan),
            ];
        });

        return $hasil;
    }

    public function konfirmasiTerkirim(KabarWhatsapp $kabar, User $admin): KabarWhatsapp
    {
        $kabar = DB::transaction(function () use ($kabar, $admin): KabarWhatsapp {
            $laporan = LaporanBanjir::query()->lockForUpdate()->findOrFail($kabar->laporan_banjir_id);
            $terkunci = KabarWhatsapp::query()->lockForUpdate()->findOrFail($kabar->id);

            if ($terkunci->laporan_banjir_id !== $laporan->id) {
                throw new DomainException('Kabar tidak lagi terhubung ke laporan ini.');
            }

            if ($terkunci->status_pengiriman !== KabarWhatsapp::STATUS_MENUNGGU_KONFIRMASI) {
                throw new DomainException('Kabar ini tidak menunggu konfirmasi.');
            }
            if (! $laporan->setuju_dihubungi) {
                throw new DomainException('Pelapor tidak menyetujui untuk dihubungi melalui WhatsApp.');
            }
            if ($terkunci->status_laporan !== $laporan->status) {
                throw new DomainException('Status laporan berubah setelah tautan dibuka. Buat kabar baru untuk status terbaru.');
            }

            $terkunci->update([
                'status_pengiriman' => KabarWhatsapp::STATUS_TERKIRIM,
                'dikirim_pada' => now(),
            ]);
            $laporan->update(['sudah_dikabari' => true]);
            AuditLog::catat(
                'kabar_whatsapp.terkonfirmasi',
                $laporan,
                "Admin mengonfirmasi kabar WhatsApp laporan {$laporan->kode_pelacakan}; log #{$terkunci->id}.",
                $admin,
            );

            return $terkunci->fresh();
        });

        Cache::forget('admin.sidebar.kabar_count');

        return $kabar;
    }
}

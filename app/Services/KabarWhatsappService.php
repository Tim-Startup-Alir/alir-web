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
            $kabar = KabarWhatsapp::query()->create([
                'laporan_banjir_id' => $terkunci->id,
                'template_whatsapp_id' => $template->id,
                'dikirim_oleh' => $admin->id,
                'status_laporan' => $terkunci->status,
                'nomor_tujuan' => $nomor,
                'pesan' => $pesan,
                'dikirim_pada' => now(),
            ]);
            $terkunci->update(['sudah_dikabari' => true]);

            AuditLog::catat(
                'kabar_whatsapp.kirim',
                $terkunci,
                "Kabar WhatsApp laporan {$terkunci->kode_pelacakan} dikirim untuk status {$terkunci->status}; log #{$kabar->id}.",
                $admin,
            );

            return [
                'kabar' => $kabar,
                'url' => 'https://wa.me/'.$nomor.'?text='.rawurlencode($pesan),
            ];
        });

        Cache::forget('admin.sidebar.kabar_count');

        return $hasil;
    }
}

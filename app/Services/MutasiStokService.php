<?php

namespace App\Services;

use App\Models\Inventaris;
use App\Models\KomunitasRelawan;
use App\Models\MutasiStok;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MutasiStokService
{
    public function catat(
        Inventaris $inventaris,
        KomunitasRelawan $komunitas,
        string $jenis,
        int $jumlah,
        string $keterangan,
        string $tanggal,
        string $idempotencyKey,
        ?int $permintaanLogistikId = null,
        string $statusKonfirmasi = MutasiStok::STATUS_MENUNGGU
    ): MutasiStok {
        return DB::transaction(function () use (
            $inventaris,
            $komunitas,
            $jenis,
            $jumlah,
            $keterangan,
            $tanggal,
            $idempotencyKey,
            $permintaanLogistikId,
            $statusKonfirmasi
        ): MutasiStok {
            $terkunci = Inventaris::query()
                ->where('komunitas_relawan_id', $komunitas->id)
                ->lockForUpdate()
                ->findOrFail($inventaris->id);

            $mutasiSebelumnya = MutasiStok::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($mutasiSebelumnya) {
                $dataSama = (int) $mutasiSebelumnya->inventaris_id === (int) $terkunci->id
                    && $mutasiSebelumnya->jenis === $jenis
                    && (int) $mutasiSebelumnya->jumlah === $jumlah
                    && $mutasiSebelumnya->keterangan === $keterangan
                    && $mutasiSebelumnya->tanggal->toDateString() === $tanggal;

                if (! $dataSama) {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'Form mutasi ini sudah digunakan untuk data yang berbeda. Muat ulang halaman sebelum mencoba lagi.',
                    ]);
                }

                return $mutasiSebelumnya;
            }

            if ($jenis === 'keluar'
                && $jumlah > $terkunci->stok) {
                $satuan = $terkunci->satuan_perlu_diperbarui
                    ? ''
                    : ' '.$terkunci->satuan_tampilan;

                throw ValidationException::withMessages([
                    'jumlah' => "Stok tidak mencukupi. Stok tersedia {$terkunci->stok}{$satuan}.",
                ]);
            }

            return $terkunci->mutasiStok()->create([
                'jenis' => $jenis,
                'jumlah' => $jumlah,
                'keterangan' => $keterangan,
                'tanggal' => $tanggal,
                'idempotency_key' => $idempotencyKey,
                'permintaan_logistik_id' => $permintaanLogistikId,
                'status_konfirmasi' => $statusKonfirmasi,
            ]);
        });
    }
}

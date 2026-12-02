<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\KomunitasRelawan;
use App\Models\Posko;
use App\Models\User;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PoskoKomunitasService
{
    public const CACHE_KEY_POSKO_PUBLIK = 'alir.peta_publik.posko.v1';

    /**
     * Membuat atau memperbarui posko komunitas beserta pernyataan luar cakupan (FR-29).
     *
     * @param  array<string, mixed>  $data
     */
    public function simpan(KomunitasRelawan $komunitas, User $actor, array $data, ?Posko $posko = null): Posko
    {
        $hasil = DB::transaction(function () use ($komunitas, $actor, $data, $posko): Posko {
            $atribut = [
                'nama' => $data['nama'],
                'alamat' => $data['alamat'] ?? null,
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
                'radius_m' => $data['radius_m'],
            ];

            $pratinjau = new Posko($atribut);
            if ($pratinjau->diLuarCakupan()) {
                if (empty($data['pernyataan_luar_cakupan'])) {
                    throw new DomainException('Koordinat posko berada di luar 3 kelurahan pilot. Centang pernyataan kesiapan risiko.');
                }
                $atribut['pernyataan_luar_cakupan_pada'] = $posko?->pernyataan_luar_cakupan_pada ?? now();
            } else {
                $atribut['pernyataan_luar_cakupan_pada'] = null;
            }

            if ($posko) {
                $posko->update($atribut);
                AuditLog::catat('posko.ubah', $posko, "Memperbarui posko {$posko->nama}", $actor);
            } else {
                $posko = $komunitas->posko()->create($atribut);
                AuditLog::catat('posko.tambah', $posko, "Menambah posko {$posko->nama}", $actor);
            }

            return $posko->refresh();
        });

        $this->bersihkanCachePublik();

        return $hasil;
    }

    /**
     * Menghapus posko bila tidak lagi dirujuk oleh distribusi bantuan atau relasi terikat lainnya.
     */
    public function hapus(Posko $posko, User $actor): void
    {
        if ($posko->distribusiBantuan()->exists()) {
            throw new DomainException("Posko {$posko->nama} tidak dapat dihapus karena masih dirujuk oleh riwayat distribusi bantuan.");
        }

        if ($posko->komunitasRelawan->posko()->count() <= 1) {
            throw new DomainException('Komunitas wajib memiliki minimal 1 posko aktif.');
        }

        try {
            DB::transaction(function () use ($posko, $actor): void {
                $nama = $posko->nama;
                $komunitas = $posko->komunitasRelawan;
                $posko->delete();
                AuditLog::catat('posko.hapus', $komunitas, "Menghapus posko {$nama}", $actor);
            });
        } catch (QueryException) {
            throw new DomainException("Posko {$posko->nama} tidak dapat dihapus karena masih digunakan pada data operasional lain.");
        }

        $this->bersihkanCachePublik();
    }

    /**
     * Mengubah izin tampil publik posko & area layanan (S8: hanya oleh komunitas sendiri).
     */
    public function ubahIzinPublik(KomunitasRelawan $komunitas, User $actor, bool $izin): KomunitasRelawan
    {
        DB::transaction(function () use ($komunitas, $actor, $izin): void {
            $komunitas->update(['izin_tampil_publik' => $izin]);
            $label = $izin ? 'mengaktifkan' : 'menonaktifkan';
            AuditLog::catat('komunitas.izin_publik', $komunitas, "Komunitas {$label} izin tampil posko & area layanan di peta publik", $actor);
        });

        $this->bersihkanCachePublik();

        return $komunitas->refresh();
    }

    public function bersihkanCachePublik(): void
    {
        Cache::forget(self::CACHE_KEY_POSKO_PUBLIK);
    }
}

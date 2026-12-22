<?php

namespace App\Services;

use App\Models\PermintaanLogistik;
use DomainException;

class KodePermintaanLogistikService
{
    public const PREFIX_KODE = 'LOG-';

    public const KARAKTER_KODE = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function buatKode(): string
    {
        for ($i = 0; $i < 20; $i++) {
            $kode = self::PREFIX_KODE.$this->acak();
            if (! PermintaanLogistik::where('kode_permintaan', $kode)->exists()) {
                return $kode;
            }
        }

        throw new DomainException('Gagal membuat kode permintaan unik.');
    }

    public static function normalisasiKode(?string $kode): string
    {
        $bersih = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $kode));
        if ($bersih === '') {
            return '';
        }

        $suffix = str_starts_with($bersih, 'LOG') ? substr($bersih, 3) : $bersih;

        return 'LOG-'.$suffix;
    }

    private function acak(): string
    {
        $kode = '';
        $panjangKarakter = strlen(self::KARAKTER_KODE);
        for ($i = 0; $i < 6; $i++) {
            $kode .= self::KARAKTER_KODE[random_int(0, $panjangKarakter - 1)];
        }

        return $kode;
    }
}

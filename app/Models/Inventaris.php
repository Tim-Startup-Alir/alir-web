<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stok tidak disimpan sebagai kolom; dihitung dari mutasi_stok (masuk - keluar).
 */
#[Table('inventaris')]
#[Fillable(['komunitas_relawan_id', 'nama_barang', 'kategori', 'satuan', 'stok_minimum'])]
class Inventaris extends Model
{
    protected function casts(): array
    {
        return [
            'stok_minimum' => 'integer',
        ];
    }

    protected function satuanPerluDiperbarui(): Attribute
    {
        return Attribute::get(fn (): bool => $this->satuanMengandungAngka());
    }

    protected function satuanTampilan(): Attribute
    {
        return Attribute::get(fn (): string => $this->satuanMengandungAngka()
            ? 'Satuan perlu diperbarui'
            : (string) $this->getAttribute('satuan'));
    }

    private function satuanMengandungAngka(): bool
    {
        return preg_match('/\d/', (string) $this->getAttribute('satuan')) === 1;
    }

    public function komunitasRelawan(): BelongsTo
    {
        return $this->belongsTo(KomunitasRelawan::class);
    }

    public function mutasiStok(): HasMany
    {
        return $this->hasMany(MutasiStok::class);
    }

    public function detailPermintaan(): HasMany
    {
        return $this->hasMany(DetailPermintaan::class);
    }

    /**
     * Stok tersedia saat ini.
     */
    protected function stok(): Attribute
    {
        return Attribute::get(function (): int {
            if (array_key_exists('jumlah_masuk', $this->attributes)
                && array_key_exists('jumlah_keluar', $this->attributes)) {
                return (int) $this->attributes['jumlah_masuk'] - (int) $this->attributes['jumlah_keluar'];
            }

            $masuk = (int) $this->mutasiStok()->where('jenis', 'masuk')
                ->where('status_konfirmasi', 'dikonfirmasi')->sum('jumlah');
            $keluar = (int) $this->mutasiStok()->where('jenis', 'keluar')
                ->where('status_konfirmasi', 'dikonfirmasi')->sum('jumlah');

            return $masuk - $keluar;
        });
    }

    /**
     * Level stok untuk indikator inventaris sesuai batas minimum komunitas.
     * kritis  : stok habis or at/below the configured critical threshold
     * menipis : stok positif dan <= stok_minimum
     * aman    : selain itu
     */
    protected function levelStok(): Attribute
    {
        return Attribute::get(function (): string {
            $stok = $this->stok;
            $persenKritis = (int) config('alir.stok.persen_kritis', 50);

            return match (true) {
                $stok <= 0 => 'kritis',
                $stok * 100 <= $this->stok_minimum * $persenKritis => 'kritis',
                $stok <= $this->stok_minimum => 'menipis',
                default => 'aman',
            };
        });
    }

    /**
     * cekStokMinimum() pada class diagram.
     */
    public function isStokMenipis(): bool
    {
        return $this->level_stok !== 'aman';
    }
}

<?php

namespace App\Models;

use App\Services\KodePermintaanLogistikService;
use DomainException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Draft dan pengajuan tidak memesan stok. Ketersediaan diperiksa saat pengajuan, persetujuan,
 * dan distribusi dalam transaksi yang mengunci baris inventaris.
 */
#[Table('permintaan_logistik')]
#[Fillable([
    'komunitas_relawan_id', 'penugasan_id', 'disetujui_oleh', 'tenggat', 'status', 'alasan', 'keterangan', 'diproses_pada',
    'diajukan_pada', 'kode_permintaan',
])]
class PermintaanLogistik extends Model
{
    protected static function booted(): void
    {
        static::creating(function (self $permintaan) {
            if (blank($permintaan->kode_permintaan)) {
                $permintaan->kode_permintaan = app(KodePermintaanLogistikService::class)->buatKode();
            }
        });
    }

    public const STATUS_UTAMA = ['draft', 'diajukan', 'dibatalkan'];

    public const STATUS = ['draft', 'diajukan', 'disetujui', 'disetujui_sebagian', 'ditolak', 'dibatalkan', 'didistribusikan'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'tenggat' => 'datetime',
            'diproses_pada' => 'datetime',
            'diajukan_pada' => 'datetime',
        ];
    }

    public function komunitasRelawan(): BelongsTo
    {
        return $this->belongsTo(KomunitasRelawan::class);
    }

    public function penugasan(): BelongsTo
    {
        return $this->belongsTo(Penugasan::class)->withTrashed();
    }

    public function penyetuju(): BelongsTo
    {
        return $this->belongsTo(User::class, 'disetujui_oleh');
    }

    public function detail(): HasMany
    {
        return $this->hasMany(DetailPermintaan::class);
    }

    public function mutasiStok(): HasMany
    {
        return $this->hasMany(MutasiStok::class);
    }

    public function distribusiBantuan(): HasMany
    {
        return $this->hasMany(DistribusiBantuan::class);
    }

    /**
     * FR-12: Tim Startup ALIR menyetujui penuh atau sebagian.
     *
     * @param  array<int, int>  $jumlahDisetujui  [detail_permintaan_id => jumlah]; item yang tidak disebut = disetujui penuh
     *
     * @throws DomainException bila status bukan diajukan, jumlah melebihi permintaan, atau stok tidak cukup
     */
    public function setujui(User $admin, array $jumlahDisetujui = []): void
    {
        DB::transaction(function () use ($admin, $jumlahDisetujui) {
            $permintaan = self::query()->lockForUpdate()->findOrFail($this->id);
            $permintaan->pastikanStatus('diajukan');
            $sebagian = false;
            $jumlahTotalDisetujui = 0;

            foreach ($permintaan->detail()->with('inventaris')->orderBy('inventaris_id')->get() as $detail) {
                $jumlah = $jumlahDisetujui[$detail->id] ?? $detail->jumlah_diminta;

                if (! is_int($jumlah) || $jumlah < 0 || $jumlah > $detail->jumlah_diminta) {
                    throw new DomainException("Jumlah disetujui untuk {$detail->inventaris->nama_barang} harus 0 s.d. {$detail->jumlah_diminta}.");
                }

                $permintaan->pastikanStokCukup($detail->inventaris_id, $jumlah);
                $detail->update(['jumlah_disetujui' => $jumlah]);
                $sebagian = $sebagian || $jumlah < $detail->jumlah_diminta;
                $jumlahTotalDisetujui += $jumlah;
            }

            if ($jumlahTotalDisetujui < 1) {
                throw new DomainException('Setujui minimal satu unit barang sebelum memproses permintaan.');
            }

            $permintaan->update([
                'status' => $sebagian ? 'disetujui_sebagian' : 'disetujui',
                'disetujui_oleh' => $admin->id,
                'diproses_pada' => now(),
            ]);
        });
    }

    private function pastikanStatus(string ...$status): void
    {
        if (! in_array($this->status, $status, true)) {
            throw new DomainException("Permintaan berstatus '{$this->status}' tidak dapat diproses.");
        }
    }

    /**
     * Kunci baris inventaris saat persetujuan untuk memastikan jumlah yang disetujui tersedia.
     */
    private function pastikanStokCukup(int $inventarisId, int $jumlah): Inventaris
    {
        $inventaris = Inventaris::query()
            ->where('komunitas_relawan_id', $this->komunitas_relawan_id)
            ->lockForUpdate()
            ->findOrFail($inventarisId);

        if ($jumlah > $inventaris->stok) {
            throw new DomainException("Stok {$inventaris->nama_barang} tidak cukup (tersedia {$inventaris->stok}, dibutuhkan {$jumlah}).");
        }

        return $inventaris;
    }
}

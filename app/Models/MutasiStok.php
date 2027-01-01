<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Support\Facades\DB;
use DomainException;

#[Table('mutasi_stok')]
#[Fillable(['inventaris_id', 'permintaan_logistik_id', 'jenis', 'jumlah', 'keterangan', 'tanggal', 'idempotency_key', 'status_konfirmasi', 'dikonfirmasi_oleh', 'dikonfirmasi_pada', 'alasan_penolakan'])]
class MutasiStok extends Model
{
    protected function casts(): array
    {
        return [
            'jumlah' => 'integer',
            'tanggal' => 'datetime',
            'dikonfirmasi_pada' => 'datetime',
        ];
    }

    public const STATUS_MENUNGGU = 'menunggu';
    public const STATUS_DIKONFIRMASI = 'dikonfirmasi';
    public const STATUS_DITOLAK = 'ditolak';

    #[Scope]
    protected function menungguKonfirmasi(Builder $query): void
    {
        $query->where('status_konfirmasi', self::STATUS_MENUNGGU);
    }

    #[Scope]
    protected function memengaruhiStok(Builder $query): void
    {
        $query->where('status_konfirmasi', self::STATUS_DIKONFIRMASI);
    }

    public function inventaris(): BelongsTo
    {
        return $this->belongsTo(Inventaris::class);
    }

    public function permintaanLogistik(): BelongsTo
    {
        return $this->belongsTo(PermintaanLogistik::class);
    }

    public function pengonfirmasi(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dikonfirmasi_oleh');
    }

    public function konfirmasi(User $admin): void
    {
        DB::transaction(function () use ($admin): void {
            $mutasi = self::query()->lockForUpdate()->findOrFail($this->id);
            if ($mutasi->status_konfirmasi !== self::STATUS_MENUNGGU) {
                throw new DomainException('Mutasi hanya dapat dikonfirmasi saat berstatus menunggu konfirmasi.');
            }

            $inventaris = Inventaris::query()->lockForUpdate()->findOrFail($mutasi->inventaris_id);
            if ($mutasi->jenis === 'keluar' && $mutasi->jumlah > $inventaris->stok) {
                throw new DomainException("Stok {$inventaris->nama_barang} tidak cukup (tersedia {$inventaris->stok}, dibutuhkan {$mutasi->jumlah}).");
            }

            $mutasi->update([
                'status_konfirmasi' => self::STATUS_DIKONFIRMASI,
                'dikonfirmasi_oleh' => $admin->id,
                'dikonfirmasi_pada' => now(),
                'alasan_penolakan' => null,
            ]);
        });
    }

    public function tolak(User $admin, string $alasan): void
    {
        DB::transaction(function () use ($admin, $alasan): void {
            $mutasi = self::query()->lockForUpdate()->findOrFail($this->id);
            if ($mutasi->status_konfirmasi !== self::STATUS_MENUNGGU) {
                throw new DomainException('Mutasi hanya dapat ditolak saat berstatus menunggu konfirmasi.');
            }

            $mutasi->update([
                'status_konfirmasi' => self::STATUS_DITOLAK,
                'dikonfirmasi_oleh' => $admin->id,
                'dikonfirmasi_pada' => now(),
                'alasan_penolakan' => $alasan,
            ]);
        });
    }
}

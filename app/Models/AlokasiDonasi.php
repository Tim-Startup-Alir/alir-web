<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Table('alokasi_donasi')]
#[Fillable([
    'transaksi_donasi_id', 'wishlist_donasi_id', 'dialokasikan_oleh', 'nominal', 'otomatis', 'catatan',
])]
class AlokasiDonasi extends Model
{
    protected function casts(): array
    {
        return [
            'nominal' => 'integer',
            'otomatis' => 'boolean',
        ];
    }

    public function transaksiDonasi(): BelongsTo
    {
        return $this->belongsTo(TransaksiDonasi::class);
    }

    public function wishlistDonasi(): BelongsTo
    {
        return $this->belongsTo(WishlistDonasi::class);
    }

    public function pengalokasi(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dialokasikan_oleh');
    }
}

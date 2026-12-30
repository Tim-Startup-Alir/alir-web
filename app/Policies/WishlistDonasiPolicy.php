<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WishlistDonasi;

class WishlistDonasiPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isKomunitas() && $user->komunitasRelawan !== null;
    }

    public function view(User $user, WishlistDonasi $wishlist): bool
    {
        return $user->isKomunitas()
            && $user->komunitasRelawan?->id === $wishlist->komunitas_relawan_id;
    }

    /** Komunitas relawan yang disetujui dan aktif boleh memposting wishlist. */
    public function create(User $user): bool
    {
        $komunitas = $user->isKomunitas() ? $user->komunitasRelawan : null;

        return $user->is_active
            && $komunitas !== null
            && $komunitas->status_pendaftaran === 'disetujui';
    }

    public function update(User $user, WishlistDonasi $wishlist): bool
    {
        return $this->view($user, $wishlist) && $wishlist->status !== 'ditutup';
    }

    public function tutup(User $user, WishlistDonasi $wishlist): bool
    {
        return $this->view($user, $wishlist) && $wishlist->status !== 'ditutup';
    }

    public function delete(User $user, WishlistDonasi $wishlist): bool
    {
        return $this->view($user, $wishlist);
    }

    public function catatRealisasi(User $user, WishlistDonasi $wishlist): bool
    {
        return $this->view($user, $wishlist);
    }
}

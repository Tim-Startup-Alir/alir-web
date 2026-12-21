<?php

namespace App\Policies;

use App\Models\Inventaris;
use App\Models\User;

class InventarisPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isKomunitas() && $user->komunitasRelawan !== null;
    }

    public function view(User $user, Inventaris $inventaris): bool
    {
        return $user->isKomunitas()
            && $user->komunitasRelawan?->id === $inventaris->komunitas_relawan_id;
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Inventaris $inventaris): bool
    {
        return $this->view($user, $inventaris);
    }

    public function delete(User $user, Inventaris $inventaris): bool
    {
        return $this->view($user, $inventaris);
    }
}

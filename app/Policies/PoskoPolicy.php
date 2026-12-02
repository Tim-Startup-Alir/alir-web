<?php

namespace App\Policies;

use App\Models\Posko;
use App\Models\User;

class PoskoPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isKomunitas() && $user->komunitasRelawan !== null;
    }

    public function view(User $user, Posko $posko): bool
    {
        return $user->isKomunitas()
            && $user->komunitasRelawan?->id === $posko->komunitas_relawan_id;
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Posko $posko): bool
    {
        return $this->view($user, $posko);
    }

    public function delete(User $user, Posko $posko): bool
    {
        return $this->view($user, $posko);
    }
}

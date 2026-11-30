<?php

namespace App\Policies;

use App\Models\Carrier;
use App\Models\User;

/** Staff may read; only the administrator changes configuration. */
class CarrierPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, Carrier $model): bool
    {
        return $user->isStaff();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Carrier $model): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Carrier $model): bool
    {
        return $user->isAdmin();
    }
}

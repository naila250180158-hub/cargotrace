<?php

namespace App\Policies;

use App\Models\Location;
use App\Models\User;

/** Staff may read; only the administrator changes configuration. */
class LocationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, Location $model): bool
    {
        return $user->isStaff();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Location $model): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Location $model): bool
    {
        return $user->isAdmin();
    }
}

<?php

namespace App\Policies;

use App\Models\Unit;
use App\Models\User;

/** Who can manage units. Only administrators can (A3). */
class UnitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdministrator();
    }

    public function create(User $user): bool
    {
        return $user->isAdministrator();
    }

    public function update(User $user, Unit $unit): bool
    {
        return $user->isAdministrator();
    }
}

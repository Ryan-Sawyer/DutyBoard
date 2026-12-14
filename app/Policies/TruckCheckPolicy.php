<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\TruckCheck;
use App\Models\User;

/**
 * Who can do what with truck checks.
 *
 * Everyone completes checks (A5). Supervisors and administrators see every
 * check and review deficiencies (A6). Crew see the checks they completed.
 */
class TruckCheckPolicy
{
    /** The list of every check, with deficiencies and history by unit. */
    public function viewAny(User $user): bool
    {
        return $user->role->atLeast(Role::Supervisor);
    }

    public function view(User $user, TruckCheck $check): bool
    {
        return $user->role->atLeast(Role::Supervisor) || $check->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function review(User $user, TruckCheck $check): bool
    {
        return $user->role->atLeast(Role::Supervisor);
    }
}

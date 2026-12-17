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
 * Supervisors and administrators run the truck check report (A11).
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

    /** The truck check report and its CSV downloads (A11). */
    public function report(User $user): bool
    {
        return $user->role->atLeast(Role::Supervisor);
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

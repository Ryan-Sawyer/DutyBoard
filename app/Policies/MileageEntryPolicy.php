<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\MileageEntry;
use App\Models\User;

/**
 * Who can do what with run mileage.
 *
 * Everyone enters mileage (A7). Supervisors and administrators see every
 * entry. Crew see the entries they made or were on the crew for.
 */
class MileageEntryPolicy
{
    /** The list of every entry, by unit and date. */
    public function viewAny(User $user): bool
    {
        return $user->role->atLeast(Role::Supervisor);
    }

    public function view(User $user, MileageEntry $entry): bool
    {
        return $user->role->atLeast(Role::Supervisor)
            || $entry->user_id === $user->id
            || $entry->crew()->whereKey($user->id)->exists();
    }

    public function create(User $user): bool
    {
        return true;
    }
}

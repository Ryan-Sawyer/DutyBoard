<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\MileageEntry;
use App\Models\User;

/**
 * Who can do what with run mileage.
 *
 * Everyone enters mileage (A7). Supervisors and administrators see every
 * entry and correct entries (A8). Administrators remove a run logged twice
 * (decision 0012). Crew see the entries they made or were on the crew for.
 * Supervisors and administrators run the mileage report (A11).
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

    /** The mileage report and its CSV downloads (A11). */
    public function report(User $user): bool
    {
        return $user->role->atLeast(Role::Supervisor);
    }

    public function create(User $user): bool
    {
        return true;
    }

    /**
     * Correct an entry, with a reason (A8). Nobody can change or delete one
     * any other way. A removed duplicate can't be corrected.
     */
    public function correct(User $user, MileageEntry $entry): bool
    {
        return $user->role->atLeast(Role::Supervisor) && ! $entry->isRemoved();
    }

    /**
     * Remove a run that was logged twice, with a reason (decision 0012).
     * The row stays, with its values cleared and who removed it.
     */
    public function removeDuplicate(User $user, MileageEntry $entry): bool
    {
        return $user->role->atLeast(Role::Administrator) && ! $entry->isRemoved();
    }
}

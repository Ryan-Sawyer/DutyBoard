<?php

namespace App\Policies;

use App\Models\User;

/** Who can change the truck check checklist. Only administrators can (A4). */
class ChecklistTemplatePolicy
{
    public function update(User $user): bool
    {
        return $user->isAdministrator();
    }
}

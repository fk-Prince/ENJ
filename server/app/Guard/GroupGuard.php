<?php

namespace App\Guard;

use App\Models\Group;
use App\Models\User;

class GroupGuard
{
    /** Members of an active group, and the office of its school. */
    public static function requireView(User $user, Group $group): void
    {
        $allowed = ($user->isOffice() && $group->school_id === null)
            || SchoolGuard::covers($user, $group->school_id)
            || ($group->is_active && $group->members()->whereKey($user->id)->exists());

        abort_unless($allowed, 403, 'Insufficient permissions');
    }
}

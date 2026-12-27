<?php

namespace App\Guard;

use App\Enums\UserRole;
use App\Models\User;

class SchoolGuard
{
    /** Super admins look after every school, the rest of the office only after the ones they work at. Null is what belongs to all schools. */
    public static function covers(User $user, ?int $schoolId): bool
    {
        return $user->hasRole(UserRole::SuperAdmin) || ($user->isOffice() && $schoolId !== null && in_array($schoolId, $user->schoolIds(), true));
    }

    public static function requireCovers(User $user, ?int $schoolId): void
    {
        abort_unless(self::covers($user, $schoolId), 403, 'This belongs to another school.');
    }
}

<?php

namespace App\Guard;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Permission checks live in this folder. A "require" method stops the request when the user
 * may not do something, a "can" method only answers yes or no.
 */
class AuthGuard
{
    /** @param  UserRole|array<UserRole>  $roles  One of these is enough. */
    public static function requireRole(?User $user, UserRole|array $roles, string $message = 'Insufficient permissions'): User
    {
        abort_unless($user, 401, 'Unauthenticated.');
        abort_unless($user->hasRole(...(is_array($roles) ? $roles : [$roles])), 403, $message);

        return $user;
    }
}

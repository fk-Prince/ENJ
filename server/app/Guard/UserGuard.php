<?php

namespace App\Guard;

use App\Enums\UserRole;
use App\Models\User;

class UserGuard
{
    /** Changing a password or role means taking over an account, so only a super admin may change one of the office. Teachers are managed by the school admins of every branch they work at. */
    public static function canManage(User $user, User $person): bool
    {
        return $user->isOffice() && User::managedBy($user)->whereKey($person->id)->exists();
    }

    public static function requireManage(User $user, User $person): void
    {
        abort_unless(self::canManage($user, $person), 403, 'You can only change accounts of your own school, and only an administrator can change the ones of the office.');
    }

    /**
     * Whoever decides how someone logs in can log in as them. So for a teacher who also works at a branch this person
     * doesn't look after, that is up to a super admin.
     */
    public static function canChangeLogin(User $user, User $person): bool
    {
        return $user->hasRole(UserRole::SuperAdmin) || ! $person->personel || ! array_diff($person->schoolIds(), $user->schoolIds());
    }

    public static function requireChangeLogin(User $user, User $person): void
    {
        abort_unless(self::canChangeLogin($user, $person), 403, 'This person also works at another school, so only an administrator can do this.');
    }

    /** Phone, address, birth date, documents and the like of people who work here. */
    public static function canSeeStaffDetails(User $user): bool
    {
        return $user->isAdmin();
    }

    /** For what only people who work here have, like an employee number. */
    public static function requireStaff(User $person): void
    {
        abort_unless($person->personel, 422, 'This is only for people who work at a school.');
    }

    /** @return array<UserRole> The kinds of accounts this person may give someone. */
    public static function rolesGivenBy(User $user): array
    {
        return match ($user->role) {
            UserRole::SuperAdmin => UserRole::cases(),
            UserRole::SchoolAdmin => [UserRole::Student, UserRole::Teacher, UserRole::Parent],
            UserRole::SchoolRegistrar => [UserRole::Student, UserRole::Parent],
            default => [],
        };
    }
}

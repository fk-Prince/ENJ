<?php

namespace App\Guard;

use App\Enums\UserRole;
use App\Models\Photo;
use App\Models\PortfolioItem;
use App\Models\User;
use App\Support\Settings;

class ProfileGuard
{
    /** The whole profile: yourself, the office that looks after the account, teachers of the student, and the student's parents. */
    public static function canViewAll(User $viewer, User $person): bool
    {
        return $viewer->is($person)
            || UserGuard::canManage($viewer, $person)
            || ($viewer->hasRole(UserRole::Teacher) && $person->classes()->where('teacher_id', $viewer->id)->exists())
            || $person->guardians()->whereKey($viewer->id)->exists();
    }

    /** Name, photo, about, and what both are in. */
    public static function canView(User $viewer, User $person): bool
    {
        return self::canViewAll($viewer, $person) || User::contactsOf($viewer)->whereKey($person->id)->exists();
    }

    /** Photos and the portfolio stay hidden from classmates, friends and registrars until the person turns them on. */
    public static function canViewPart(User $viewer, User $person, string $setting): bool
    {
        return $viewer->is($person)
            || (! $viewer->hasRole(UserRole::SchoolRegistrar) && self::canViewAll($viewer, $person))
            || (Settings::get($person, "privacy.{$setting}") && self::canView($viewer, $person));
    }

    /** Someone else's photo or portfolio item looks as if it doesn't exist. */
    public static function requireOwn(User $user, Photo|PortfolioItem $item): void
    {
        abort_unless($item->user_id === $user->id, 404);
    }

    /** Admins can also take something down that doesn't belong on a school website. */
    public static function requireRemove(User $user, Photo|PortfolioItem $item): void
    {
        abort_unless($item->user_id === $user->id || ($user->isAdmin() && UserGuard::canManage($user, $item->user)), 404);
    }

    public static function requireFriends(User $viewer, User $person): void
    {
        abort_unless(self::canViewFriends($viewer, $person), 403, 'Insufficient permissions');
    }

    public static function canViewFriends(User $viewer, User $person): bool
    {
        return $viewer->is($person) || ($viewer->isAdmin() && UserGuard::canManage($viewer, $person));
    }

    public static function requirePart(User $viewer, User $person, string $setting): void
    {
        abort_unless(self::canViewPart($viewer, $person, $setting), 403, 'Insufficient permissions');
    }

    public static function requireView(User $viewer, User $person): void
    {
        abort_unless(self::canView($viewer, $person), 403, 'Insufficient permissions');
    }
}

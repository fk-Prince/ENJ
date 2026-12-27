<?php

namespace App\Guard;

use App\Enums\UserRole;
use App\Enums\Website;
use App\Models\User;
use App\Service\MicrosoftLoginService;

/** Who logs in with a password, who with Microsoft, and on which website. */
class LoginGuard
{
    /** The portal is only for students, the eLMS is for everyone. */
    public static function canUseWebsite(User $user, Website $website): bool
    {
        return $website !== Website::Portal || $user->hasRole(UserRole::Student);
    }

    public static function canUsePassword(User $user): bool
    {
        return ! ($user->hasRole(UserRole::SuperAdmin) && self::superAdminsUseMicrosoft());
    }

    /** The rest of the office only has a password. */
    public static function canUseMicrosoft(User $user): bool
    {
        return ! $user->isOffice() || ! self::canUsePassword($user);
    }

    /** Without a working Microsoft log in the password stays, so nobody is locked out. */
    public static function superAdminsUseMicrosoft(): bool
    {
        return config('elms.super_admins_use_microsoft') && app(MicrosoftLoginService::class)->isSetUp();
    }
}

<?php

namespace App\Guard;

use App\Models\Friendship;
use App\Models\User;

/** Other people get a 404, so they can't find out that a friendship exists. */
class FriendshipGuard
{
    /** Only the person who got the request can accept it. */
    public static function requireReceiver(User $user, Friendship $friendship): void
    {
        abort_unless($friendship->addressee_id === $user->id, 404);
    }

    /** Either of the two friends. */
    public static function requireMember(User $user, Friendship $friendship): void
    {
        abort_unless(in_array($user->id, [$friendship->requester_id, $friendship->addressee_id], true), 404);
    }
}

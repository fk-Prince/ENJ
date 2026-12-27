<?php

namespace App\Guard;

use App\Models\Room;
use App\Models\User;

/** The office sees the rooms of its schools, and only admins change them. Registrars are kept from that in routes/api.php too. */
class RoomGuard
{
    public static function requireView(User $user, Room $room): void
    {
        SchoolGuard::requireCovers($user, $room->school_id);
    }

    public static function requireManage(User $user, Room $room): void
    {
        abort_unless($user->isAdmin(), 403, 'Insufficient permissions');
        SchoolGuard::requireCovers($user, $room->school_id);
    }
}

<?php

namespace App\Guard;

use App\Enums\UserRole;
use App\Models\Message;
use App\Models\User;
use App\Support\Settings;

class MessageGuard
{
    /** Only the two people in it, and only while they keep their copy. Not even admins can read along. */
    public static function requireView(User $user, Message $message): void
    {
        $allowed = ($message->recipient_id === $user->id && ! $message->recipient_removed_at)
            || ($message->sender_id === $user->id && ! $message->sender_removed_at);

        abort_unless($allowed, 404);
    }

    public static function canWriteTo(User $sender, User $recipient): bool
    {
        return User::contactsOf($sender)->whereKey($recipient->id)->exists() && self::allowsMessagesFrom($sender, $recipient);
    }

    /** Staff can always reach someone. Others not when that person turned messages off. */
    public static function allowsMessagesFrom(User $sender, User $recipient): bool
    {
        return $sender->hasRole(UserRole::Teacher) || $sender->isOffice() || Settings::get($recipient, 'privacy.messages');
    }
}

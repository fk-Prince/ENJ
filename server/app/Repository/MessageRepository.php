<?php

namespace App\Repository;

use App\Models\File;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** @extends BaseRepository<Message> */
class MessageRepository extends BaseRepository
{
    protected function model(): string
    {
        return Message::class;
    }

    /** @param  Collection<int, File>  $files */
    public function attachFiles(Message $message, Collection $files): void
    {
        $message->files()->attach($files->pluck('id'));
    }

    /** @param  array<string>  $uuids */
    public function setRead(User $user, array $uuids, bool $read): void
    {
        Message::inboxOf($user)->whereIn('uuid', $uuids)->update(['read_at' => $read ? now() : null]);
    }

    /**
     * Removes this person's copy. The message itself goes once both sides removed theirs.
     *
     * @param  array<string>  $uuids
     */
    public function removeFor(User $user, array $uuids): void
    {
        DB::transaction(function () use ($user, $uuids) {
            Message::inboxOf($user)->whereIn('uuid', $uuids)->update(['recipient_removed_at' => now()]);
            Message::sentBy($user)->whereIn('uuid', $uuids)->update(['sender_removed_at' => now()]);
            Message::whereIn('uuid', $uuids)->whereNotNull('recipient_removed_at')->whereNotNull('sender_removed_at')->delete();
        });
    }
}

<?php

namespace App\Repository;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Str;

/** @extends BaseRepository<Notification> */
class NotificationRepository extends BaseRepository
{
    protected function model(): string
    {
        return Notification::class;
    }

    /** @param  iterable<int>  $userIds */
    public function createForMany(iterable $userIds, string $text, ?int $senderId = null): void
    {
        $now = now();
        $rows = collect($userIds)->unique()->map(fn (int $id) => [
            'uuid' => (string) Str::uuid7(),
            'user_id' => $id,
            'sender_id' => $senderId,
            'text' => Str::limit($text, 250),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $rows->chunk(500)->each(fn ($chunk) => Notification::insert($chunk->values()->all()));
    }

    public function markRead(User $user, ?array $uuids): void
    {
        $user->notifications()->when($uuids, fn ($query) => $query->whereIn('uuid', $uuids))->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function removeFor(User $user, ?array $uuids): void
    {
        $user->notifications()->when($uuids, fn ($query) => $query->whereIn('uuid', $uuids))->delete();
    }
}

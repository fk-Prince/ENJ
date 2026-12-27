<?php

namespace App\Service;

use App\Models\User;
use App\Repository\NotificationRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/** The bell menu and the Notifications page. */
class NotificationService
{
    public function __construct(private NotificationRepository $notificationRepository) {}

    public function latest(User $user): Collection
    {
        return $user->notifications()->with('sender')->latest('id')->limit(200)->get();
    }

    public function unreadCount(User $user): int
    {
        return $user->notifications()->whereNull('read_at')->count();
    }

    /**
     * The logged-in person is shown as the sender, so the text doesn't need their name.
     *
     * @param  iterable<int>  $userIds
     */
    public function send(iterable $userIds, string $text): void
    {
        $this->notificationRepository->createForMany($userIds, $text, Auth::id());
    }

    /** @param  array<string>|null  $uuids  Null means all. */
    public function markRead(User $user, ?array $uuids): void
    {
        $this->notificationRepository->markRead($user, $uuids);
    }

    /** @param  array<string>|null  $uuids  Null means all. */
    public function remove(User $user, ?array $uuids): void
    {
        $this->notificationRepository->removeFor($user, $uuids);
    }
}

<?php

namespace App\Service;

use App\Models\Announcement;
use App\Models\User;
use App\Repository\AnnouncementRepository;
use Illuminate\Support\Collection;

class AnnouncementService
{
    public function __construct(private AnnouncementRepository $announcementRepository) {}

    /** Only admins see announcements that are scheduled for later. */
    public function listAnnouncement(User $user): Collection
    {
        return Announcement::query()
            ->when(! $user->isAdmin(), fn ($query) => $query->where('published_at', '<=', now()))
            ->orderByDesc('published_at')->limit(50)->get();
    }

    public function createAnnouncement(User $author, array $data): Announcement
    {
        return $this->announcementRepository->create(['published_at' => now(), ...$data, 'author_id' => $author->id]);
    }

    public function updateAnnouncement(Announcement $announcement, array $data): Announcement
    {
        return $this->announcementRepository->update($announcement, $data);
    }

    public function deleteAnnouncement(Announcement $announcement): void
    {
        $this->announcementRepository->delete($announcement);
    }
}

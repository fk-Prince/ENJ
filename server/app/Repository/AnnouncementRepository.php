<?php

namespace App\Repository;

use App\Models\Announcement;

/** @extends BaseRepository<Announcement> */
class AnnouncementRepository extends BaseRepository
{
    protected function model(): string
    {
        return Announcement::class;
    }
}

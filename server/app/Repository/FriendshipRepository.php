<?php

namespace App\Repository;

use App\Models\Friendship;

/** @extends BaseRepository<Friendship> */
class FriendshipRepository extends BaseRepository
{
    protected function model(): string
    {
        return Friendship::class;
    }
}

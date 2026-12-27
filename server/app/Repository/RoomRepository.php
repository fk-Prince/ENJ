<?php

namespace App\Repository;

use App\Models\Room;

/** @extends BaseRepository<Room> */
class RoomRepository extends BaseRepository
{
    protected function model(): string
    {
        return Room::class;
    }
}

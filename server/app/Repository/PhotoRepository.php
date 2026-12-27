<?php

namespace App\Repository;

use App\Models\Photo;

/** @extends BaseRepository<Photo> */
class PhotoRepository extends BaseRepository
{
    protected function model(): string
    {
        return Photo::class;
    }
}

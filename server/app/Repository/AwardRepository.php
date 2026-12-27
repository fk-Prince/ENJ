<?php

namespace App\Repository;

use App\Models\Award;

/** @extends BaseRepository<Award> */
class AwardRepository extends BaseRepository
{
    protected function model(): string
    {
        return Award::class;
    }
}

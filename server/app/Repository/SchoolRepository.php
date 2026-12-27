<?php

namespace App\Repository;

use App\Models\School;

/** @extends BaseRepository<School> */
class SchoolRepository extends BaseRepository
{
    protected function model(): string
    {
        return School::class;
    }
}

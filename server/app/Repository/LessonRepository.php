<?php

namespace App\Repository;

use App\Models\Lesson;

/** @extends BaseRepository<Lesson> */
class LessonRepository extends BaseRepository
{
    protected function model(): string
    {
        return Lesson::class;
    }
}

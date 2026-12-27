<?php

namespace App\Repository;

use App\Models\QuizAttempt;

/** @extends BaseRepository<QuizAttempt> */
class QuizAttemptRepository extends BaseRepository
{
    protected function model(): string
    {
        return QuizAttempt::class;
    }
}

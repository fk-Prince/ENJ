<?php

namespace App\Repository;

use App\Models\Submission;

/** @extends BaseRepository<Submission> */
class SubmissionRepository extends BaseRepository
{
    protected function model(): string
    {
        return Submission::class;
    }
}

<?php

namespace App\Repository;

use App\Models\SubmissionVersion;

/** @extends BaseRepository<SubmissionVersion> */
class SubmissionVersionRepository extends BaseRepository
{
    protected function model(): string
    {
        return SubmissionVersion::class;
    }
}

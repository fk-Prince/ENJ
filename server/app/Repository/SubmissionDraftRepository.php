<?php

namespace App\Repository;

use App\Models\SubmissionDraft;

/** @extends BaseRepository<SubmissionDraft> */
class SubmissionDraftRepository extends BaseRepository
{
    protected function model(): string
    {
        return SubmissionDraft::class;
    }
}

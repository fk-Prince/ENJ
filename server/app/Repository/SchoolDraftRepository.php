<?php

namespace App\Repository;

use App\Models\SchoolDraft;

/** @extends BaseRepository<SchoolDraft> */
class SchoolDraftRepository extends BaseRepository
{
    protected function model(): string
    {
        return SchoolDraft::class;
    }
}

<?php

namespace App\Repository;

use App\Models\Term;

/** @extends BaseRepository<Term> */
class TermRepository extends BaseRepository
{
    protected function model(): string
    {
        return Term::class;
    }
}

<?php

namespace App\Repository;

use App\Models\Program;

/** @extends BaseRepository<Program> */
class ProgramRepository extends BaseRepository
{
    protected function model(): string
    {
        return Program::class;
    }

    /** @param  array<int>  $courseIds */
    public function addCourses(Program $program, array $courseIds): void
    {
        $program->courses()->syncWithoutDetaching($courseIds);
    }
}

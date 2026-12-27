<?php

namespace App\Repository;

use App\Models\Course;
use App\Models\Program;
use Illuminate\Support\Collection;

/** @extends BaseRepository<Course> */
class CourseRepository extends BaseRepository
{
    protected function model(): string
    {
        return Course::class;
    }

    /** @param  string[]  $uuids  the programs it is part of from now on */
    public function setPrograms(Course $course, array $uuids): void
    {
        $course->programs()->sync(Program::whereIn('uuid', $uuids)->pluck('id'));
    }

    /** @param  Collection<int, int>  $ids  the courses to pass first from now on */
    public function setPrerequisites(Course $course, Collection $ids): void
    {
        $course->prerequisites()->sync($ids);
    }
}

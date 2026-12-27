<?php

namespace App\Repository;

use App\Models\ClassSchedule;
use App\Models\CourseClass;
use Illuminate\Support\Collection;

/** @extends BaseRepository<ClassSchedule> */
class ClassScheduleRepository extends BaseRepository
{
    protected function model(): string
    {
        return ClassSchedule::class;
    }

    /** @param  Collection<int, ClassSchedule>  $times  new ones, all of them from now on */
    public function replace(CourseClass $class, Collection $times): void
    {
        $class->schedules()->delete();
        $class->schedules()->saveMany($times);
    }

    /** @param  Collection<int, ClassSchedule>  $times  new ones of different classes */
    public function addAll(Collection $times): void
    {
        ClassSchedule::insert($times->map(fn (ClassSchedule $time) => $time->only(['class_id', 'day', 'starts_at', 'ends_at', 'room_id']))->values()->all());
    }
}

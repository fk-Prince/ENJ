<?php

namespace App\Repository;

use App\Models\Activity;
use App\Models\Course;
use App\Models\CourseView;
use App\Models\User;

/** @extends BaseRepository<CourseView> */
class CourseViewRepository extends BaseRepository
{
    protected function model(): string
    {
        return CourseView::class;
    }

    /** Opening the same page again only changes the time. */
    public function record(User $user, Course $course, ?Activity $activity): void
    {
        CourseView::upsert(
            [['user_id' => $user->id, 'course_id' => $course->id, 'activity_id' => $activity?->id, 'viewed_at' => now()]],
            ['user_id', 'course_id', 'activity_id'],
            ['viewed_at'],
        );
    }
}

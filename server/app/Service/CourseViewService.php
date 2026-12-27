<?php

namespace App\Service;

use App\Guard\CourseGuard;
use App\Models\Activity;
use App\Models\Course;
use App\Models\CourseClass;
use App\Models\CourseView;
use App\Models\User;
use App\Repository\CourseViewRepository;
use Illuminate\Support\Collection;

class CourseViewService
{
    private const SHOWN = 5;

    public function __construct(private CourseViewRepository $courseViewRepository) {}

    public function record(User $user, Course $course, ?Activity $activity): void
    {
        $this->courseViewRepository->record($user, $course, $activity);
    }

    /** What was opened last by the people of a class. Students see what students opened, and only sections that are given. */
    public function latest(Course $course, ?CourseClass $class, User $viewer): Collection
    {
        return CourseView::where('course_id', $course->id)
            ->where(fn ($person) => $person
                ->where('user_id', $viewer->id)
                ->when($class, fn ($any) => $any->orWhereIn('user_id', $class->students()->select('users.id')))
                ->when($class?->teacher_id && CourseGuard::canManage($viewer, $course), fn ($any) => $any->orWhere('user_id', $class->teacher_id)))
            ->when(! CourseGuard::canManage($viewer, $course), fn ($query) => $query->where(fn ($page) => $page->whereNull('activity_id')->orWhereHas('activity', fn ($activity) => $activity
                ->givenTo($viewer))))
            ->with('activity.lesson')->orderByDesc('viewed_at')->orderByDesc('id')->limit(self::SHOWN)->get();
    }
}

<?php

namespace App\Service;

use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Collection;

class MasteryService
{
    /** Average score per course, over the activities that are graded. Best course first. */
    public function perCourse(User $student): Collection
    {
        return Submission::where('student_id', $student->id)->whereNotNull('score')
            ->whereHas('activity.course', fn ($course) => $course->visibleTo($student))
            ->with('activity.course')->get()
            ->groupBy('activity.course_id')
            ->map(fn (Collection $graded) => [
                'course' => $graded->first()->activity->course,
                'percent' => (int) round($graded->avg(fn (Submission $one) => $one->score / $one->activity->max_score * 100)),
                'graded_count' => $graded->count(),
            ])
            ->sortByDesc('percent')->values();
    }
}

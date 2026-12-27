<?php

namespace App\Service;

use App\Enums\UserRole;
use App\Models\Course;
use App\Models\CourseClass;
use App\Models\School;
use App\Models\Term;
use App\Models\User;

/** How things are in the newest open term. Of the schools the person works at, or of all for super admins. */
class SummaryService
{
    public function forOffice(User $user): array
    {
        $term = Term::current()?->loadCount('classes');
        $students = User::managedBy($user)->withRole(UserRole::Student)->where('is_active', true);
        $classes = CourseClass::visibleTo($user)->where('term_id', $term?->id);

        return [
            'term' => $term,
            'schools_count' => $user->hasRole(UserRole::SuperAdmin) ? School::count() : count($user->schoolIds()),
            'courses_count' => Course::count(),
            'students_count' => $students->count(),
            'classes_count' => $classes->count(),
            'students_without_class' => $term ? $students->clone()->withoutClassIn($term)->count() : 0,
            'classes_without_teacher' => $classes->clone()->whereNull('teacher_id')->count(),
        ];
    }
}

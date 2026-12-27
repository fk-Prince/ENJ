<?php

namespace App\Guard;

use App\Enums\UserRole;
use App\Models\ActivityComment;
use App\Models\Submission;
use App\Models\User;

class SubmissionGuard
{
    /** Read and grade it, and comment on it: the teacher of the class the student did it in, and the admins of the student's school. */
    public static function canGrade(User $user, Submission|ActivityComment $work): bool
    {
        return ($user->isAdmin() && SchoolGuard::covers($user, $work->student->student?->school_id))
            || ($user->hasRole(UserRole::Teacher) && $work->student->classes()
                ->where('classes.course_id', $work->activity->course_id)->where('classes.term_id', $work->term_id)->where('classes.teacher_id', $user->id)->exists());
    }

    public static function requireGrade(User $user, Submission $submission): void
    {
        abort_unless(self::canGrade($user, $submission), 403, 'Insufficient permissions');
    }
}

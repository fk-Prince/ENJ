<?php

namespace App\Guard;

use App\Enums\EnrollmentStatus;
use App\Models\TermEnrollment;
use App\Models\User;

/** Enrollments are for registrars and admins of the school. Nobody else gets to it. Students only see the form of their own, see TermEnrollmentService::listOwn(). */
class TermEnrollmentGuard
{
    public static function requireManage(User $user, TermEnrollment $enrollment): void
    {
        SchoolGuard::requireCovers($user, $enrollment->school_id);
    }

    /** For what the steps of the form save. */
    public static function requireChange(User $user, TermEnrollment $enrollment): void
    {
        self::requireManage($user, $enrollment);
        abort_unless($enrollment->canChange(), 409, 'This enrollment was submitted. Return it for correction to change it.');
    }

    /** For what comes after submitting. Someone else could have done it a moment ago. */
    public static function requireStatus(User $user, TermEnrollment $enrollment, EnrollmentStatus ...$statuses): void
    {
        self::requireManage($user, $enrollment);
        abort_unless(in_array($enrollment->status, $statuses, true), 409, "This can't be done now. The status of this enrollment is \"{$enrollment->status->label()}\".");
    }
}

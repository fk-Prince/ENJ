<?php

namespace App\Guard;

use App\Enums\UserRole;
use App\Models\CourseClass;
use App\Models\User;

class ClassGuard
{
    /** Students of the class while the course is active, its teacher and the admins of its school. */
    public static function canView(User $user, CourseClass $class): bool
    {
        return self::canManage($user, $class)
            || ($class->course->is_active && $class->students()->whereKey($user->id)->exists());
    }

    /** Give sections and see how the students do: the teacher of the class and the admins of its school. */
    public static function canManage(User $user, CourseClass $class): bool
    {
        return ($user->isAdmin() && SchoolGuard::covers($user, $class->school_id)) || self::teaches($user, $class);
    }

    public static function requireManage(User $user, CourseClass $class): void
    {
        abort_unless(self::canManage($user, $class), 403, 'Insufficient permissions');
    }

    /** Who is in it: also the registrar, who can't see their work. */
    public static function requireViewStudents(User $user, CourseClass $class): void
    {
        abort_unless(self::canManage($user, $class) || SchoolGuard::covers($user, $class->school_id), 403, 'Insufficient permissions');
    }

    private static function teaches(User $user, CourseClass $class): bool
    {
        return $user->hasRole(UserRole::Teacher) && $class->teacher_id === $user->id;
    }
}

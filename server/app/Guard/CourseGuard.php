<?php

namespace App\Guard;

use App\Enums\UserRole;
use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourseGuard
{
    /** Students of the course while it is active, its teachers and admins. */
    public static function canView(User $user, Course $course): bool
    {
        return self::canManage($user, $course)
            || ($course->is_active && $course->students()->whereKey($user->id)->exists());
    }

    /** Teachers with a class in this course, and admins. What a class gets is up to ClassGuard. */
    public static function canManage(User $user, Course $course): bool
    {
        return $user->isAdmin()
            || ($user->hasRole(UserRole::Teacher) && $course->classes()->where('teacher_id', $user->id)->exists());
    }

    /** Courses are for all schools, so nobody takes something away that a class of someone else still uses. */
    public static function requireUnused(User $user, Builder|HasMany $classes): void
    {
        abort_if($classes->notManagedBy($user)->exists(), 422, $user->isAdmin()
            ? 'A class of another school uses this too. Ask an administrator to remove it.'
            : 'A class of another teacher uses this too. Ask an admin to remove it.');
    }

    /** What a super admin added stays, also when the module or course around it is removed. */
    public static function requireNoDefaults(User $user, HasMany $activities): void
    {
        abort_if(! $user->hasRole(UserRole::SuperAdmin) && $activities->default()->exists(), 403, 'An administrator added sections to this, so only an administrator can remove it.');
    }

    public static function requireView(User $user, Course $course): void
    {
        abort_unless(self::canView($user, $course), 403, 'Insufficient permissions');
    }

    public static function requireManage(User $user, Course $course): void
    {
        abort_unless(self::canManage($user, $course), 403, 'Insufficient permissions');
    }
}

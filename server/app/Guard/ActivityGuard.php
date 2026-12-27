<?php

namespace App\Guard;

use App\Enums\UserRole;
use App\Models\Activity;
use App\Models\CourseClass;
use App\Models\User;

class ActivityGuard
{
    /** Students see what is given to their class. The teachers of the course and admins see everything in it. */
    public static function canView(User $user, Activity $activity): bool
    {
        return CourseGuard::canManage($user, $activity->course)
            || (CourseGuard::canView($user, $activity->course) && Activity::whereKey($activity->id)->givenTo($user)->exists());
    }

    public static function requireView(User $user, Activity $activity): void
    {
        abort_unless(self::canView($user, $activity), 403, 'Insufficient permissions');
    }

    /** The section is for all classes, so teachers only change what they added themselves, and school admins not what a super admin added. */
    public static function canEdit(User $user, Activity $activity): bool
    {
        return match (true) {
            $user->hasRole(UserRole::SuperAdmin) => true,
            $user->isAdmin() => ! $activity->isDefault(),
            default => $activity->created_by === $user->id,
        };
    }

    public static function requireEdit(User $user, Activity $activity): void
    {
        abort_unless(self::canEdit($user, $activity) && CourseGuard::canManage($user, $activity->course), 403, $activity->isDefault()
            ? 'An administrator added this, so only an administrator can change or remove it.'
            : 'Only an admin or the teacher who added this can change it.');
    }

    /**
     * For things only students do, like finishing it or handing in. It must be given to the class they are in now.
     *
     * @return CourseClass Their class.
     */
    public static function requireStudent(User $user, Activity $activity, string $message): CourseClass
    {
        AuthGuard::requireRole($user, UserRole::Student, $message);
        $class = $activity->course->classes()->visibleTo($user)->first();
        abort_unless($class && $class->activities()->whereKey($activity->id)->wherePivotNotNull('given_at')->exists(), 403, 'Your class does not have this.');
        abort_unless($class->term->is_open, 422, "{$class->term->name} is closed. You can still look at everything, but not change it.");

        return $class;
    }

    /** The due date is over for this class, and its teacher doesn't accept late work. */
    public static function requireNotClosed(Activity $activity, CourseClass $class): void
    {
        abort_if(Activity::whereKey($activity->id)->forClass($class)->firstOrFail()->isClosed(), 422, 'The due date is over, and late work is not accepted.');
    }
}

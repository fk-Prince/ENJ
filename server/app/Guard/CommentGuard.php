<?php

namespace App\Guard;

use App\Models\ActivityComment;
use App\Models\User;

class CommentGuard
{
    /** The student and whoever may grade them. Registrars, classmates and parents can't read along. */
    public static function canView(User $user, ActivityComment $comment): bool
    {
        return $comment->student_id === $user->id || SubmissionGuard::canGrade($user, $comment);
    }

    public static function requireView(User $user, ActivityComment $comment): void
    {
        abort_unless(self::canView($user, $comment), 403, 'Insufficient permissions');
    }

    /** Students only write in their newest class of the course, and only while its term is open. */
    public static function canWrite(User $user, ActivityComment $comment): bool
    {
        if ($comment->student_id !== $user->id) {
            return SubmissionGuard::canGrade($user, $comment);
        }
        $class = $comment->activity->course->classes()->visibleTo($user)->first();

        return $class && $class->term_id === $comment->term_id && $class->term->is_open;
    }

    public static function requireWrite(User $user, ActivityComment $comment): void
    {
        self::requireView($user, $comment);
        abort_unless(self::canWrite($user, $comment), 422, 'This class is over. You can still read the comments, but not write or change any.');
    }

    /** Nobody changes what someone else wrote, not even admins. */
    public static function requireChange(User $user, ActivityComment $comment): void
    {
        abort_unless($comment->author_id === $user->id, 403, 'You can only change your own comments.');
        self::requireWrite($user, $comment);
    }
}

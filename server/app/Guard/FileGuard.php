<?php

namespace App\Guard;

use App\Enums\Shelf;
use App\Enums\UserRole;
use App\Models\Course;
use App\Models\File;
use App\Models\SharedFile;
use App\Models\User;

class FileGuard
{
    /** Lockers are private: not even admins can open someone else's file there. The same for a file a student saved to submit later. */
    public static function canView(User $user, File $file): bool
    {
        return $file->uploaded_by === $user->id
            || $file->keepers()->whereKey($user->id)->exists()
            || SharedFile::whereKey($file->id)->visibleTo($user)->exists()
            || $file->portfolioItems()->with('user')->get()->contains(fn ($item) => ProfileGuard::canViewPart($user, $item->user, 'show_portfolio'))
            || ($file->activity && ActivityGuard::canView($user, $file->activity))
            || (($work = $file->submission ?? $file->submissionVersion?->submission) && SubmissionGuard::canGrade($user, $work));
    }

    public static function requireView(User $user, File $file): void
    {
        abort_unless(self::canView($user, $file), 403, 'Insufficient permissions');
    }

    /** Admins share on both shelves. Teachers share in the catalog of their own courses. */
    public static function requireShare(User $user, Shelf $shelf, ?Course $course): void
    {
        $allowed = $user->isAdmin()
            || ($shelf === Shelf::Catalog && $course && CourseGuard::canManage($user, $course));

        abort_unless($allowed, 403, 'You can only share files in the catalog of your own courses.');
    }

    /** Change a shared file or take it off its shelf: admins, and teachers for catalog files they shared themselves. */
    public static function canUnshare(User $user, File $file): bool
    {
        return $user->isAdmin()
            || ($user->hasRole(UserRole::Teacher)
                && $file->shared?->shelf === Shelf::Catalog
                && $file->uploaded_by === $user->id);
    }

    public static function requireUnshare(User $user, File $file): void
    {
        abort_unless(self::canUnshare($user, $file), 403, 'Insufficient permissions');
    }
}

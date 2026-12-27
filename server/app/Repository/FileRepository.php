<?php

namespace App\Repository;

use App\Enums\Shelf;
use App\Models\File;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** @extends BaseRepository<File> */
class FileRepository extends BaseRepository
{
    protected function model(): string
    {
        return File::class;
    }

    public function addToLocker(File $file, User $user): void
    {
        $user->locker()->syncWithoutDetaching([$file->id => ['added_at' => now()]]);
    }

    public function removeFromLocker(File $file, User $user): void
    {
        if ($user->locker()->detach($file->id)) {
            $this->release($file);
        }
    }

    public function share(File $file, Shelf $shelf, ?int $courseId): void
    {
        $file->shared()->create(['shelf' => $shelf, 'course_id' => $courseId]);
    }

    public function updateShared(File $file, string $name, ?int $courseId): File
    {
        DB::transaction(function () use ($file, $name, $courseId) {
            $file->update(['name' => $name]);
            $file->shared->update(['course_id' => $courseId]);
        });

        return $file;
    }

    public function unshare(File $file): void
    {
        $file->shared()->delete();
        $this->release($file);
    }

    /** Restarts the one-day wait before files:prune may delete the file. */
    public function release(File $file): void
    {
        $file->touch();
    }
}

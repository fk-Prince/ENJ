<?php

namespace App\Repository;

use App\Models\ActivityComment;
use App\Models\File;
use Illuminate\Support\Collection;

/** @extends BaseRepository<ActivityComment> */
class CommentRepository extends BaseRepository
{
    protected function model(): string
    {
        return ActivityComment::class;
    }

    /** @param  Collection<int, File>  $files */
    public function attachFiles(ActivityComment $comment, Collection $files): void
    {
        $comment->files()->attach($files->pluck('id'));
    }
}

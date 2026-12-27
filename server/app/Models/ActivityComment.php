<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Written by a student or by whoever grades them, about one section. The section, student and term together are one conversation. */
class ActivityComment extends Model
{
    use HasPublicId;

    protected $fillable = ['activity_id', 'student_id', 'term_id', 'author_id', 'body'];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    /** Whose conversation it is. */
    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function files(): BelongsToMany
    {
        return $this->belongsToMany(File::class, 'comment_files', 'comment_id')->orderBy('files.id');
    }

    public function scopeInConversationOf(Builder $query, self $comment): void
    {
        $query->where($comment->conversation());
    }

    /** @return array{activity_id: int, student_id: int, term_id: int} */
    public function conversation(): array
    {
        return $this->only(['activity_id', 'student_id', 'term_id']);
    }
}

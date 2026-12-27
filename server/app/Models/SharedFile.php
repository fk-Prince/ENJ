<?php

namespace App\Models;

use App\Enums\Shelf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file the school or a teacher shares, for one course or for everyone. */
class SharedFile extends Model
{
    protected $primaryKey = 'file_id';

    public $incrementing = false;

    protected $fillable = ['file_id', 'shelf', 'course_id'];

    protected $casts = ['shelf' => Shelf::class];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $either) => $either
            ->whereNull('course_id')
            ->orWhereHas('course', fn (Builder $course) => $course->visibleTo($user)));
    }
}

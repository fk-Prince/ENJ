<?php

namespace App\Models;

use App\Casts\Title;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Shown to people as a module. */
class Lesson extends Model
{
    use HasPublicId;

    protected $fillable = ['course_id', 'title', 'cover_path', 'position'];

    protected $casts = ['title' => Title::class];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** Everything in the module: handouts, texts and activities. */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class)->orderBy('position')->orderBy('id');
    }

    /** Only after withDoneBy(). A module without parts is not finished. */
    protected function isFinished(): Attribute
    {
        return Attribute::get(fn () => $this->parts_total > 0 && $this->parts_done === $this->parts_total);
    }

    /** Counts the parts of each module, and how many of them the student has done. */
    public function scopeWithDoneBy(Builder $query, User $student): void
    {
        $query->withCount([
            'activities as parts_total' => fn (Builder $parts) => $parts->currentFor($student),
            'activities as parts_done' => fn (Builder $parts) => $parts->currentFor($student)->doneBy($student),
        ]);
    }

    public function scopeUnfinishedBy(Builder $query, User $student): void
    {
        $query->where(fn (Builder $either) => $either
            ->whereDoesntHave('activities', fn (Builder $parts) => $parts->currentFor($student))
            ->orWhereHas('activities', fn (Builder $parts) => $parts->currentFor($student)->doneBy($student, false)));
    }
}

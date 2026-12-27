<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A school year or semester. In a closed one nobody enrolls or hands in anymore. */
class Term extends Model
{
    use HasPublicId;

    protected $fillable = ['name', 'starts_on', 'ends_on', 'is_open'];

    protected $attributes = ['is_open' => true];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'is_open' => 'boolean'];

    public function classes(): HasMany
    {
        return $this->hasMany(CourseClass::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(Submission::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ActivityComment::class);
    }

    /** This term itself, and others with a day in common. */
    public function scopeOverlapping(Builder $query, self $term): void
    {
        $query->where('terms.starts_on', '<=', $term->ends_on->toDateString())->where('terms.ends_on', '>=', $term->starts_on->toDateString());
    }

    public function scopeNewestFirst(Builder $query): void
    {
        $query->orderByDesc('starts_on')->orderByDesc('id');
    }

    /** The one new classes go in, unless another is chosen: the open term of today, or else the newest open one. */
    public static function current(): ?self
    {
        $open = self::where('is_open', true)->newestFirst()->get();
        $today = now(config('elms.timezone'))->toDateString();

        return $open->first(fn (self $term) => $term->starts_on->toDateString() <= $today && $term->ends_on->toDateString() >= $today) ?? $open->first();
    }
}

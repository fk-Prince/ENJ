<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student who started a quiz with a time limit. It goes away once the quiz is submitted. */
class QuizAttempt extends Model
{
    /** The browser submits when the time is over. This is how long it may take to arrive. */
    private const GRACE_SECONDS = 15;

    public $timestamps = false;

    protected $fillable = ['activity_id', 'student_id', 'term_id', 'started_at', 'ends_at', 'answers'];

    protected $casts = ['started_at' => 'datetime', 'ends_at' => 'datetime', 'answers' => 'array'];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /** What is sent now doesn't count anymore, only what was saved. */
    public function isExpired(): bool
    {
        return $this->ends_at->lt(now()->subSeconds(self::GRACE_SECONDS));
    }

    public function scopeExpired(Builder $query): void
    {
        $query->where('ends_at', '<', now()->subSeconds(self::GRACE_SECONDS));
    }

    public function secondsLeft(): int
    {
        return max(0, (int) now()->diffInSeconds($this->ends_at));
    }
}

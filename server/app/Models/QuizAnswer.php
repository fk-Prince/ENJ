<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a student chose for one question. */
class QuizAnswer extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $fillable = ['submission_id', 'question_id', 'choice_id'];

    public function question(): BelongsTo
    {
        return $this->belongsTo(QuizQuestion::class);
    }

    public function choice(): BelongsTo
    {
        return $this->belongsTo(QuizChoice::class);
    }

    /** By the text, because two questions of a matching quiz can have the same right answer. */
    public function isCorrect(): bool
    {
        return $this->choice?->text === $this->question->rightChoice->text;
    }
}

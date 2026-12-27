<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The newest work of a student for a section in one term. Only this one counts, the earlier ones are its versions. */
class Submission extends Model
{
    use HasPublicId;

    public $timestamps = false;

    protected $fillable = ['activity_id', 'student_id', 'term_id', 'file_id', 'submitted_at', 'score', 'feedback', 'graded_at'];

    protected $casts = ['submitted_at' => 'datetime', 'graded_at' => 'datetime', 'score' => 'float'];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    /** Empty for a quiz. */
    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    /** What they submitted before this, the newest first. */
    public function versions(): HasMany
    {
        return $this->hasMany(SubmissionVersion::class)->orderByDesc('number');
    }

    /** Which one of their submissions it is, from 1. */
    public function number(): int
    {
        return $this->versions->count() + 1;
    }

    /** For a quiz: one for each question, with all that is needed to say whether it is right. */
    public function quizAnswers(): HasMany
    {
        return $this->hasMany(QuizAnswer::class)->with(['choice', 'question.rightChoice']);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Work a student submitted before they submitted another one. The newest one is the Submission itself, and only that one counts. */
class SubmissionVersion extends Model
{
    public $timestamps = false;

    protected $fillable = ['submission_id', 'number', 'file_id', 'submitted_at', 'score', 'feedback', 'graded_at'];

    protected $casts = ['number' => 'integer', 'submitted_at' => 'datetime', 'graded_at' => 'datetime', 'score' => 'float'];

    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }
}

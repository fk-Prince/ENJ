<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A file a student saved to submit later. Only they see it. They can't submit anything else until it is submitted or removed. */
class SubmissionDraft extends Model
{
    public $timestamps = false;

    protected $fillable = ['activity_id', 'student_id', 'term_id', 'file_id', 'saved_at'];

    protected $casts = ['saved_at' => 'datetime'];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }
}

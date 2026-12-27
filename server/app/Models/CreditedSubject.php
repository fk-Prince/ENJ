<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A subject someone finished at another school, and the course here that it counts as. */
class CreditedSubject extends Model
{
    public $timestamps = false;

    protected $fillable = ['term_enrollment_id', 'course_id', 'title', 'grade', 'units'];

    protected $casts = ['units' => 'float'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(TermEnrollment::class, 'term_enrollment_id');
    }
}

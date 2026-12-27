<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone opened the modules of a course, or with an activity: that section. */
class CourseView extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'course_id', 'activity_id', 'viewed_at'];

    protected $casts = ['viewed_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }
}

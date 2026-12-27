<?php

namespace App\Models;

use App\Casts\SchoolDateTime;
use Illuminate\Database\Eloquent\Model;

/** What one class gets of a section: since when, and until when to hand in. Read it with Activity::forClass() or inClasses(). */
class ClassActivity extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $fillable = ['class_id', 'activity_id', 'given_at', 'due_at', 'allow_late'];

    protected $casts = ['given_at' => 'datetime', 'due_at' => SchoolDateTime::class, 'allow_late' => 'boolean'];
}

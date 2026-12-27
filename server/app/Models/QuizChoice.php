<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An answer students can choose. Which one is right only goes out through QuizResource. */
class QuizChoice extends Model
{
    public $timestamps = false;

    protected $fillable = ['activity_id', 'question_id', 'text', 'is_correct', 'position'];

    protected $casts = ['is_correct' => 'boolean', 'position' => 'integer'];
}

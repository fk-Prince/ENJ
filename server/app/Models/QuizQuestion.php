<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Its choices are in Activity::quizChoices(), together with those of the other questions. */
class QuizQuestion extends Model
{
    use HasPublicId;

    public $timestamps = false;

    protected $fillable = ['activity_id', 'text', 'position'];

    protected $casts = ['position' => 'integer'];

    public function rightChoice(): HasOne
    {
        return $this->hasOne(QuizChoice::class, 'question_id')->where('is_correct', true);
    }
}

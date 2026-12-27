<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A quiz with a time limit that a student is answering now. Only for that student. */
class QuizAttemptResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'ends_at' => $this->ends_at,
            // The clock of their computer can be wrong.
            'seconds_left' => $this->resource->secondsLeft(),
            // An object, also when it is empty.
            'answers' => (object) $this->answers,
        ];
    }
}

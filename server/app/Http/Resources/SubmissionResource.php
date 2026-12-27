<?php

namespace App\Http\Resources;

use App\Models\SubmissionVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SubmissionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // A quiz has only one. In lists of what is due, only the newest work is loaded.
        $versions = $this->resource->relationLoaded('versions') ? $this->versions : ($this->file_id === null ? collect() : null);

        return [
            'uuid' => $this->uuid,
            'number' => $this->when($versions !== null, fn () => $versions->count() + 1),
            'submitted_at' => $this->submitted_at,
            'score' => $this->score,
            'feedback' => $this->feedback,
            'graded_at' => $this->graded_at,
            // A quiz has answers instead of a file.
            'file' => $this->file?->only(['uuid', 'name', 'size_bytes']),
            'quiz_result' => $this->when($this->file_id === null && $this->resource->relationLoaded('quizAnswers'), fn () => QuizResource::result($this->resource)),
            'earlier' => $this->when($versions !== null, fn () => $versions->map(fn (SubmissionVersion $version) => [
                ...$version->only(['number', 'submitted_at', 'score', 'feedback', 'graded_at']),
                'file' => $version->file->only(['uuid', 'name', 'size_bytes']),
            ])->values()),
            'student' => $this->whenLoaded('student', fn () => ['uuid' => $this->student->uuid, 'name' => $this->student->name]),
        ];
    }
}

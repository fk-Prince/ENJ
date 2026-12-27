<?php

namespace App\Http\Resources;

use App\Enums\UserRole;
use App\Guard\ActivityGuard;
use App\Models\Submission;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ActivityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'type' => $this->type,
            'title' => $this->title,
            'instructions' => $this->instructions,
            'max_score' => $this->max_score,
            'max_submissions' => $this->submissionsAllowed(),
            // Of a quiz, in minutes.
            'time_limit' => $this->time_limit,
            'due_at' => $this->due_at,
            'allow_late' => $this->allow_late ?? true,
            // Not yet for this class: empty.
            'given_at' => $this->given_at,
            'can_edit' => $this->unless($request->user()->hasRole(UserRole::Student), fn () => ActivityGuard::canEdit($request->user(), $this->resource)),
            'class' => $this->whenLoaded('courseClass', fn () => $this->courseClass->only(['uuid', 'code'])),
            'position' => $this->position,
            'lesson_uuid' => $this->whenLoaded('lesson', fn () => $this->lesson->uuid),
            'file' => $this->whenLoaded('file', fn () => $this->file->only(['uuid', 'name', 'mime_type', 'size_bytes'])),
            // Not in lists of what is due.
            'quiz' => $this->when($this->type->isQuiz() && $this->resource->relationLoaded('quizQuestions'), fn () => new QuizResource($this->resource)),
            'is_finished' => $this->whenHas('is_finished'),
            'is_opened' => $this->whenHas('is_opened'),
            // For the teacher and admins: how the class did.
            'submissions_count' => $this->whenHas('submissions_count'),
            'graded_count' => $this->whenHas('graded_count'),
            'score_avg' => $this->whenHas('score_avg'),
            'waiting_count' => $this->whenHas('waiting_count'),
            'waiting_since' => $this->whenHas('waiting_since'),
            'course' => $this->whenLoaded('course', fn () => CourseResource::brief($this->course)),
            // Students get their own submission only, see ActivityController.
            'submission' => $this->when(
                $request->user()->hasRole(UserRole::Student) && $this->resource->relationLoaded('submissions'),
                fn () => $this->ownSubmission() ? new SubmissionResource($this->ownSubmission()) : null,
            ),
            // Their file that waits to be submitted. Nobody else gets to know about it.
            'draft' => $this->when(
                $request->user()->hasRole(UserRole::Student) && $this->resource->relationLoaded('drafts'),
                fn () => ($draft = $this->drafts->first()) ? ['file' => $draft->file->only(['uuid', 'name', 'size_bytes']), 'saved_at' => $draft->saved_at] : null,
            ),
        ];
    }

    /** In lists of all classes, the one of the same term. */
    private function ownSubmission(): ?Submission
    {
        return $this->resource->relationLoaded('courseClass')
            ? $this->submissions->firstWhere('term_id', $this->courseClass->term_id)
            : $this->submissions->first();
    }
}

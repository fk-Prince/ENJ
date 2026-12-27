<?php

namespace App\Http\Resources;

use App\Enums\ActivityType;
use App\Enums\UserRole;
use App\Models\QuizAnswer;
use App\Models\QuizQuestion;
use App\Models\Submission;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/** The questions of a quiz. Only teachers and admins get the right answers before it is submitted, and students get nothing of a quiz with a time limit before they start it. */
class QuizResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isStaff = $request->user()->isAdmin() || $request->user()->hasRole(UserRole::Teacher);
        $isMatching = $this->type === ActivityType::Matching;
        // Only their own work is loaded, see Activity::workOf. When it isn't loaded, the questions stay hidden.
        $submission = $isStaff ? null : $this->own('submissions');
        $attempt = $isStaff ? null : $this->own('quizAttempts');
        $isHidden = ! $isStaff && $this->time_limit !== null && ! $submission && ! $attempt;
        $choices = $this->quizChoices->groupBy('question_id');

        return [
            'questions_count' => $this->quizQuestions->count(),
            'questions' => $isHidden ? [] : $this->quizQuestions->map(fn (QuizQuestion $question) => [
                'uuid' => $question->uuid,
                'question' => $question->text,
                ...($isMatching ? [] : ['choices' => $choices[$question->id]->pluck('text')]),
                ...($isStaff ? $this->key($choices[$question->id], $isMatching) : []),
            ]),
            // The box of a matching quiz. Sorted, so the order doesn't tell which answer belongs to which question.
            'answers' => $this->when($isMatching && ! $isStaff, fn () => $isHidden ? [] : $this->quizChoices->pluck('text')->sort(SORT_STRING)->sort(SORT_NATURAL | SORT_FLAG_CASE)->values()),
            'extra_answers' => $this->when($isMatching && $isStaff, fn () => $this->quizChoices->whereNull('question_id')->pluck('text')),
            // Someone started or submitted it, so the questions can't change anymore.
            'is_answered' => $this->whenHas('is_answered', fn (bool $isAnswered) => $isAnswered || $this->is_started),
            // For students, while they are answering it.
            'attempt' => $this->when(! $isStaff && ($this->time_limit !== null || $attempt), fn () => $attempt ? new QuizAttemptResource($attempt) : null),
            // For students, once they submitted it.
            'result' => $this->when($submission !== null, fn () => self::result($submission)),
        ];
    }

    /** What a student answered to each question. */
    public static function result(Submission $submission): array
    {
        return $submission->quizAnswers->sortBy('question.position')->values()->map(fn (QuizAnswer $answer) => [
            'question_uuid' => $answer->question->uuid,
            'answer' => $answer->choice?->text,
            'is_correct' => $answer->isCorrect(),
            'right_answer' => $answer->question->rightChoice->text,
        ])->all();
    }

    private function own(string $relation): ?Model
    {
        return $this->resource->relationLoaded($relation) ? $this->resource->getRelation($relation)->first() : null;
    }

    private function key(Collection $choices, bool $isMatching): array
    {
        return $isMatching ? ['answer' => $choices->first()->text] : ['right' => $choices->search(fn ($choice) => $choice->is_correct)];
    }
}

<?php

namespace App\Http\Requests\Concerns;

use App\Models\Activity;
use App\Models\CourseClass;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Validation\Validator;

/** What one class gets of a section: whether it is given, until when to submit, and whether late work is accepted. */
trait PlansForClass
{
    /** What to save for the class. */
    public function plan(): array
    {
        return Arr::only($this->validated(), ['is_given', 'due_at', 'allow_late']);
    }

    private function planRules(): array
    {
        return [
            'is_given' => ['sometimes', 'boolean'],
            'due_at' => ['nullable', 'date'],
            'allow_late' => ['sometimes', 'boolean'],
        ];
    }

    /** @param  Activity|null  $activity  Null for a new one, which is given unless the request says no. */
    private function checkPlan(Validator $validator, CourseClass $class, ?Activity $activity, bool $hasScore): void
    {
        $now = $activity ? Activity::whereKey($activity->id)->forClass($class)->firstOrFail() : null;
        $wasGiven = $now?->isGiven() ?? false;
        $isGiven = $this->has('is_given') ? $this->boolean('is_given') : ($now ? $wasGiven : true);

        if ($hasScore && $isGiven && ! $this->filled('due_at') && ($this->has('due_at') || ! $now?->due_at)) {
            $validator->errors()->add('due_at', __('validation.required', ['attribute' => __('validation.attributes.due_at')]));
        }
        if ($wasGiven && ! $isGiven) {
            $ofClass = fn (HasMany $work) => $work->whereIn('student_id', $class->students()->select('users.id'))->where('term_id', $class->term_id)->exists();
            // Files they saved to submit later don't count, because nobody else may know about them.
            if ($ofClass($activity->submissions())) {
                $validator->errors()->add('is_given', 'Students already submitted work for this, so they keep seeing it.');
            } elseif ($ofClass($activity->quizAttempts())) {
                $validator->errors()->add('is_given', 'Students already started this quiz, so they keep seeing it.');
            }
        }
    }
}

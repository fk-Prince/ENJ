<?php

namespace App\Http\Requests\Concerns;

use App\Enums\ActivityType;
use App\Models\Activity;
use Illuminate\Validation\Validator;

/** The questions of a quiz with their right answers. */
trait HasQuiz
{
    private function quizRules(ActivityType $type, bool $isNew): array
    {
        $answer = ['required', 'string', 'max:200'];

        return [
            'questions' => [$isNew ? 'required' : 'sometimes', 'required', 'array', 'list', 'max:50'],
            'questions.*.question' => ['required', 'string', 'max:500'],
            ...($type === ActivityType::Matching ? [
                'questions.*.answer' => $answer,
                // Null or an empty list removes them all.
                'extra_answers' => ['sometimes', 'nullable', 'array', 'list', 'max:20'],
                'extra_answers.*' => $answer,
            ] : [
                'questions.*.choices' => ['required', 'array', 'list', 'min:2', 'max:6'],
                'questions.*.choices.*' => $answer,
                // Which of the choices, from 0.
                'questions.*.right' => ['required', 'integer', 'min:0'],
            ]),
        ];
    }

    /** One point for each question, unless the teacher enters something else. */
    private function fillQuizScore(bool $isNew): void
    {
        $count = is_array($this->input('questions')) ? count($this->input('questions')) : 0;
        if ($count && ($isNew || $this->has('max_score')) && ! $this->filled('max_score')) {
            $this->merge(['max_score' => $count]);
        }
    }

    /** What the rules can't say. Only when the questions are complete. */
    private function checkQuiz(Validator $validator, ActivityType $type, ?Activity $activity): void
    {
        $errors = $validator->errors();
        if ($this->hasFile('file')) {
            $errors->add('file', 'A quiz has questions instead of a file. Remove the file, or choose another type.');
        }
        if ($activity && $this->has('max_score') && (int) $this->input('max_score') !== $activity->max_score && ($activity->submissions()->exists() || $activity->quizAttempts()->exists())) {
            $errors->add('max_score', "Students already answered this quiz, so its highest score can't change anymore.");
        }
        if ($errors->hasAny(['questions', 'questions.*', 'extra_answers', 'extra_answers.*'])) {
            return;
        }
        $type === ActivityType::Matching ? $this->checkExtraAnswers($validator, $activity) : $this->checkChoices($validator);
    }

    private function checkExtraAnswers(Validator $validator, ?Activity $activity): void
    {
        $old = $activity?->quizChoices()->get() ?? collect();
        $right = $this->has('questions') ? array_column($this->input('questions'), 'answer') : $old->whereNotNull('question_id')->pluck('text')->all();
        $extra = $this->has('extra_answers') ? $this->input('extra_answers') ?? [] : $old->whereNull('question_id')->pluck('text')->all();

        foreach (array_filter($extra, fn (string $answer) => in_array($answer, $right, true)) as $index => $answer) {
            $validator->errors()->add("extra_answers.{$index}", 'This is the right answer of a question. Enter a wrong one.');
        }
    }

    private function checkChoices(Validator $validator): void
    {
        foreach ($this->input('questions', []) as $index => $question) {
            if ($question['right'] >= count($question['choices'])) {
                $validator->errors()->add("questions.{$index}.right", 'Mark the right answer.');
            }
            foreach ($question['choices'] as $place => $choice) {
                if (array_search($choice, $question['choices'], true) !== $place) {
                    $validator->errors()->add("questions.{$index}.choices.{$place}", 'This choice is there twice. Enter another one.');
                }
            }
        }
    }
}

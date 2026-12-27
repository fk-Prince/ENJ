<?php

namespace App\Repository;

use App\Models\Activity;
use App\Models\QuizAnswer;
use App\Models\QuizChoice;
use App\Models\QuizQuestion;
use App\Models\Submission;
use Illuminate\Support\Arr;

/** @extends BaseRepository<QuizQuestion> */
class QuizRepository extends BaseRepository
{
    protected function model(): string
    {
        return QuizQuestion::class;
    }

    /**
     * Everything in order.
     *
     * @param  array<array{text: string, choices: array<array{text: string, is_correct: bool}>}>  $questions
     * @param  array<string>  $extra  Wrong answers that belong to no question.
     */
    public function replace(Activity $activity, array $questions, array $extra = []): void
    {
        $activity->quizChoices()->delete();
        $activity->quizQuestions()->delete();
        $choices = [];
        foreach ($questions as $index => $question) {
            $id = $this->create(['activity_id' => $activity->id, 'text' => $question['text'], 'position' => $index + 1])->id;
            array_push($choices, ...array_map(fn (array $choice) => ['question_id' => $id, ...$choice], $question['choices']));
        }
        array_push($choices, ...array_map(fn (string $text) => ['question_id' => null, 'text' => $text, 'is_correct' => false], $extra));
        QuizChoice::insert(Arr::map($choices, fn (array $choice, int $index) => [...$choice, 'activity_id' => $activity->id, 'position' => $index + 1]));
    }

    /** @param  array<int, ?int>  $choices  The id of the choice by the id of the question. */
    public function answer(Submission $submission, array $choices): void
    {
        QuizAnswer::insert(array_map(fn (int $question, ?int $choice) => ['submission_id' => $submission->id, 'question_id' => $question, 'choice_id' => $choice], array_keys($choices), $choices));
    }
}

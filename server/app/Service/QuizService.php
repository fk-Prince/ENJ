<?php

namespace App\Service;

use App\Enums\ActivityType;
use App\Guard\ActivityGuard;
use App\Models\Activity;
use App\Models\Course;
use App\Models\CourseClass;
use App\Models\QuizAttempt;
use App\Models\QuizChoice;
use App\Models\QuizQuestion;
use App\Models\Submission;
use App\Models\User;
use App\Repository\QuizAttemptRepository;
use App\Repository\QuizRepository;
use App\Repository\SubmissionRepository;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class QuizService
{
    private const ALREADY_SUBMITTED = 'You already submitted this quiz.';

    private const NOT_STARTED = 'Start this quiz first.';

    private const TIME_IS_OVER = 'Your time is over, and your answers were submitted.';

    public function __construct(
        private QuizRepository $quizRepository,
        private QuizAttemptRepository $quizAttemptRepository,
        private SubmissionRepository $submissionRepository,
        private SubmissionService $submissionService,
    ) {}

    /**
     * Saves the questions of a quiz. Call it in a transaction.
     *
     * @param  array  $data  See HasQuiz for the keys. What is missing stays as it is.
     */
    public function save(Activity $activity, array $data): void
    {
        if (! Arr::hasAny($data, ['questions', 'extra_answers'])) {
            return;
        }
        // Not while a student is starting or submitting it.
        Activity::whereKey($activity->id)->lockForUpdate()->first();
        $choices = $activity->quizChoices()->get();
        $oldQuestions = $activity->quizQuestions()->get()->map(fn (QuizQuestion $question) => [
            'text' => $question->text,
            'choices' => $choices->where('question_id', $question->id)->map(fn (QuizChoice $choice) => ['text' => $choice->text, 'is_correct' => $choice->is_correct])->values()->all(),
        ])->all();
        $oldExtra = $choices->whereNull('question_id')->pluck('text')->all();

        $questions = isset($data['questions']) ? array_map($this->withChoices(...), $data['questions']) : $oldQuestions;
        $extra = array_key_exists('extra_answers', $data) ? $data['extra_answers'] ?? [] : $oldExtra;

        if ($questions === $oldQuestions && $extra === $oldExtra) {
            return;
        }
        if ($activity->submissions()->exists() || $activity->quizAttempts()->exists()) {
            throw ValidationException::withMessages(['questions' => "Students already answered this quiz, so its questions and answers can't change anymore."]);
        }
        $this->quizRepository->replace($activity, $questions, $extra);
    }

    /**
     * For a quiz with a time limit. Starting again gives the same attempt, with what was saved.
     *
     * @return Activity With the questions and the attempt, for QuizResource.
     */
    public function start(Activity $activity, CourseClass $class, User $student): Activity
    {
        abort_unless($activity->type->isQuiz(), 422, 'This is not a quiz.');
        abort_if($this->submitExpired($activity, $student) > 0, 409, self::TIME_IS_OVER);

        return DB::transaction(function () use ($activity, $class, $student) {
            abort_if($this->submissionService->earlierWork($activity, $class, $student) !== null, 409, self::ALREADY_SUBMITTED);
            if (! $this->attemptOf($activity, $class, $student)) {
                // The questions stay the same from now on, see save().
                $timeLimit = Activity::whereKey($activity->id)->sharedLock()->firstOrFail()->time_limit;
                abort_if($timeLimit === null, 422, 'This quiz has no time limit.');
                ActivityGuard::requireNotClosed($activity, $class);
                $this->quizAttemptRepository->create([
                    'activity_id' => $activity->id, 'student_id' => $student->id, 'term_id' => $class->term_id,
                    'started_at' => now(), 'ends_at' => $this->endsAt($activity, $class, $timeLimit), 'answers' => [],
                ]);
            }

            return Activity::whereKey($activity->id)->with(['quizQuestions', 'quizChoices', ...Activity::workOf($student, $class->term_id)])->firstOrFail();
        });
    }

    /**
     * Keeps the answers of a quiz with a time limit until it is submitted.
     *
     * @param  array<string, string|int|null>  $answers  See submit(). They replace what was saved.
     */
    public function saveAnswers(Activity $activity, CourseClass $class, User $student, array $answers): QuizAttempt
    {
        abort_if($this->submitExpired($activity, $student) > 0, 409, self::TIME_IS_OVER);

        return DB::transaction(function () use ($activity, $class, $student, $answers) {
            abort_if($this->submissionService->earlierWork($activity, $class, $student) !== null, 409, self::ALREADY_SUBMITTED);
            $attempt = $this->attemptOf($activity, $class, $student) ?? abort(409, self::NOT_STARTED);
            abort_if($attempt->isExpired(), 409, self::TIME_IS_OVER);
            $this->chosen($activity, $answers);
            $given = array_filter($answers, fn (string|int|null $answer) => $answer !== null);

            return $this->quizAttemptRepository->update($attempt, ['answers' => $activity->type === ActivityType::Matching ? $given : array_map(intval(...), $given)]);
        });
    }

    /**
     * Grades it right away. There is only one try.
     *
     * @param  array<string, string|int|null>  $answers  By the uuid of the question: the text of the answer in a matching quiz, or which choice it is, from 0. Questions may stay open.
     */
    public function submit(Activity $activity, CourseClass $class, User $student, array $answers): Submission
    {
        abort_unless($activity->type->isQuiz(), 422, 'This is not a quiz. Submit a file instead.');

        return DB::transaction(function () use ($activity, $class, $student, $answers) {
            if ($submission = $this->submissionService->earlierWork($activity, $class, $student)) {
                // With a time limit, the server may have been faster than the browser. Then the student just gets the result.
                abort_if($activity->time_limit === null, 409, self::ALREADY_SUBMITTED);

                return $submission->load(['file', 'quizAnswers']);
            }
            $attempt = $this->attemptOf($activity, $class, $student);
            // The questions stay the same until this is saved.
            $activity = Activity::whereKey($activity->id)->sharedLock()->firstOrFail();
            if (! $attempt) {
                abort_if($activity->time_limit !== null, 409, self::NOT_STARTED);
                ActivityGuard::requireNotClosed($activity, $class);
            }
            if ($attempt?->isExpired()) {
                return $this->gradeSaved($activity, $attempt);
            }

            return $this->grade($activity, $student->id, $class->term_id, $this->chosen($activity, $answers), $attempt);
        });
    }

    /**
     * Submits what was saved in quizzes whose time is over, for students who didn't come back. It also counts when the term is closed by now, or the class doesn't have the quiz anymore.
     *
     * @param  Course|Activity|null  $of  Only the quizzes of this course, or this quiz.
     * @return int How many.
     */
    public function submitExpired(Course|Activity|null $of = null, ?User $student = null): int
    {
        $expired = QuizAttempt::expired()
            ->when($of instanceof Course, fn ($attempts) => $attempts->whereIn('activity_id', Activity::where('course_id', $of->id)->select('id')))
            ->when($of instanceof Activity, fn ($attempts) => $attempts->where('activity_id', $of->id))
            ->when($student, fn ($attempts) => $attempts->where('student_id', $student->id))
            ->orderBy('id')->get();
        $count = 0;

        foreach ($expired as $attempt) {
            try {
                $count += (int) DB::transaction(fn () => $this->submitSaved($attempt));
            } catch (Throwable $error) {
                // The others still count, and this one is tried again in a minute.
                report($error);
            }
        }

        return $count;
    }

    /** @return bool False when another request was faster, or the quiz is gone. */
    private function submitSaved(QuizAttempt $attempt): bool
    {
        // Other requests of this student wait, see SubmissionService::earlierWork.
        User::whereKey($attempt->student_id)->lockForUpdate()->first();
        $activity = Activity::whereKey($attempt->activity_id)->sharedLock()->first();
        $attempt = QuizAttempt::find($attempt->id);

        return $activity && $attempt && $this->gradeSaved($activity, $attempt);
    }

    private function gradeSaved(Activity $activity, QuizAttempt $attempt): Submission
    {
        return $this->grade($activity, $attempt->student_id, $attempt->term_id, $this->chosen($activity, $attempt->answers, false), $attempt);
    }

    /** @param  array<int, ?int>  $chosen  See chosen(). */
    private function grade(Activity $activity, int $studentId, int $termId, array $chosen, ?QuizAttempt $attempt): Submission
    {
        $submission = $this->submissionRepository->create([
            'activity_id' => $activity->id, 'student_id' => $studentId, 'term_id' => $termId,
            // Never after the end, so it isn't late when the due date was the end.
            'submitted_at' => $attempt?->ends_at->isPast() ? $attempt->ends_at : now(),
        ]);
        $this->quizRepository->answer($submission, $chosen);
        $right = $submission->quizAnswers()->get()->filter->isCorrect()->count();
        if ($attempt) {
            $this->quizAttemptRepository->delete($attempt);
        }

        return $this->submissionRepository->update($submission, ['score' => round($right / count($chosen) * $activity->max_score, 2), 'graded_at' => now()])->load(['file', 'quizAnswers']);
    }

    private function attemptOf(Activity $activity, CourseClass $class, User $student): ?QuizAttempt
    {
        return $activity->quizAttempts()->where('student_id', $student->id)->where('term_id', $class->term_id)->first();
    }

    /** Not after the due date, when late work isn't accepted. */
    private function endsAt(Activity $activity, CourseClass $class, int $timeLimit): Carbon
    {
        $planned = Activity::whereKey($activity->id)->forClass($class)->firstOrFail();
        $endsAt = now()->addMinutes($timeLimit);

        return ! $planned->allow_late && $planned->due_at?->lt($endsAt) ? Carbon::instance($planned->due_at) : $endsAt;
    }

    /** A question from the form, as QuizRepository::replace wants it. */
    private function withChoices(array $question): array
    {
        return [
            'text' => $question['question'],
            'choices' => isset($question['choices'])
                ? Arr::map($question['choices'], fn (string $text, int $index) => ['text' => $text, 'is_correct' => $index === (int) $question['right']])
                : [['text' => $question['answer'], 'is_correct' => true]],
        ];
    }

    /**
     * @param  bool  $mustFit  Otherwise questions stay open when their answer isn't in this quiz.
     * @return array<int, ?int> The id of the choice by the id of each question.
     */
    private function chosen(Activity $activity, array $answers, bool $mustFit = true): array
    {
        $questions = $activity->quizQuestions()->get();
        $choices = $activity->quizChoices()->get();
        $isMatching = $activity->type === ActivityType::Matching;
        $given = array_filter($answers, is_scalar(...));

        $chosen = $questions->mapWithKeys(fn (QuizQuestion $question) => [$question->id => ! isset($given[$question->uuid]) ? null : ($isMatching
            ? $choices->firstWhere('text', '===', (string) $given[$question->uuid])
            : $choices->where('question_id', $question->id)->values()->get(is_numeric($given[$question->uuid]) ? (int) $given[$question->uuid] : -1))?->id])->all();
        if (! $mustFit) {
            return $chosen;
        }

        // Each answer in the box can be used once. The same text can be in there twice.
        $inBox = array_count_values($choices->pluck('text')->all());
        $fits = count(array_filter($chosen)) === count($given)
            && (! $isMatching || collect(array_count_values($given))->every(fn (int $times, string|int $text) => $times <= $inBox[$text]));
        if (! $fits) {
            throw ValidationException::withMessages(['answers' => "These answers don't fit this quiz. Your teacher may have changed it. Refresh the page and try again."]);
        }

        return $chosen;
    }
}

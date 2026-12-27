<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Course;
use App\Models\QuizAttempt;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

/** Quizzes with a time limit: the student starts them, and the server submits what was saved when the time is over. */
class TimedQuizTest extends TestCase
{
    private const CHOICE = [
        'type' => 'multiple_choice', 'title' => 'Numbers', 'time_limit' => 3,
        'questions' => [['question' => 'Two plus two', 'choices' => ['3', '4', '5'], 'right' => 1], ['question' => 'Three plus three', 'choices' => ['6', '7'], 'right' => 0]],
    ];

    private const MATCHING = [
        'type' => 'matching', 'title' => 'Devices', 'time_limit' => 3,
        'questions' => [['question' => 'Joins networks', 'answer' => 'Router'], ['question' => 'Joins computers', 'answer' => 'Switch']],
        'extra_answers' => ['Zebra'],
    ];

    private User $teacher;

    private User $ana;

    private User $ben;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->teacher = User::factory()->teacher()->create();
        [$this->ana, $this->ben] = User::factory()->student()->count(2)->create();
        $this->course = $this->course($this->teacher, [$this->ana, $this->ben]);
        $this->course->lessons()->create(['title' => 'One', 'position' => 1]);
    }

    private function body(array $quiz): array
    {
        return ['lesson_uuid' => $this->course->lessons()->value('uuid'), 'class_uuid' => $this->firstClass($this->course)->uuid, 'due_at' => now()->addDay()->toISOString(), ...$quiz];
    }

    /** Added by the teacher. Ana is logged in afterwards. */
    private function quiz(array $quiz = self::CHOICE): array
    {
        $data = $this->actingAs($this->teacher)->postJson("/api/courses/{$this->course->uuid}/activities", $this->body($quiz))->assertCreated()->json('data');
        $this->actingAs($this->ana);

        return $data;
    }

    /** @param  array<string|int|null>  $answers  In the order of the questions. */
    private function answers(array $quiz, array $answers): array
    {
        return ['answers' => array_combine(array_column($quiz['quiz']['questions'], 'uuid'), $answers)];
    }

    private function start(array $quiz): TestResponse
    {
        return $this->postJson("/api/activities/{$quiz['uuid']}/quiz/start");
    }

    private function save(array $quiz, array $answers): TestResponse
    {
        return $this->putJson("/api/activities/{$quiz['uuid']}/quiz/answers", $this->answers($quiz, $answers));
    }

    private function submit(array $quiz, array $answers): TestResponse
    {
        return $this->postJson("/api/activities/{$quiz['uuid']}/quiz", $this->answers($quiz, $answers));
    }

    /** @return array{0: float, 1: string} The score and when it was submitted. */
    private function work(User $student): array
    {
        $submission = Submission::where('student_id', $student->id)->sole();

        return [$submission->score, $submission->submitted_at->toISOString()];
    }

    public function test_a_quiz_of_3_minutes(): void
    {
        $quiz = $this->quiz();
        $url = "/api/activities/{$quiz['uuid']}";
        $end = now()->addMinutes(3)->toISOString();

        $this->getJson($url)->assertJsonPath('data.time_limit', 3)->assertJsonPath('data.quiz.attempt', null)->assertJsonPath('data.quiz.questions_count', 2)->assertJsonPath('data.quiz.questions', []);
        $started = $this->start($quiz)->assertOk()->assertJsonPath('data.ends_at', $end)->assertJsonPath('data.seconds_left', 180)
            ->assertJsonPath('data.quiz.questions.0', ['uuid' => $quiz['quiz']['questions'][0]['uuid'], 'question' => 'Two plus two', 'choices' => ['3', '4', '5']]);
        $this->assertStringContainsString('"answers":{}', $started->getContent());

        // Starting again or loading the page again gives no more time, and keeps the answers.
        $this->travel(1)->minutes();
        $this->save($quiz, ['1', null])->assertOk()->assertExactJson(['data' => ['ends_at' => $end, 'seconds_left' => 120]]);
        $first = $quiz['quiz']['questions'][0]['uuid'];
        $this->start($quiz)->assertOk()->assertJsonPath('data.ends_at', $end)->assertJsonPath('data.seconds_left', 120)->assertJsonPath('data.answers', [$first => 1]);
        foreach ([$this->getJson($url)->json('data'), $this->getJson("/api/courses/{$this->course->uuid}")->json('data.activities.0')] as $page) {
            $this->assertSame(['ends_at' => $end, 'seconds_left' => 120, 'answers' => [$first => 1]], $page['quiz']['attempt']);
            $this->assertCount(2, $page['quiz']['questions']);
        }
        $this->assertSame(1, QuizAttempt::count());

        // What is saved replaces the earlier answers.
        $this->save($quiz, [null, 0])->assertOk();
        $this->submit($quiz, [1, 0])->assertCreated()->assertJsonPath('data.score', 2)->assertJsonPath('data.submitted_at', now()->toISOString());
        $this->assertSame(0, QuizAttempt::count());
        $this->getJson($url)->assertJsonPath('data.quiz.attempt', null)->assertJsonCount(2, 'data.quiz.questions')->assertJsonPath('data.quiz.result.1.right_answer', '6')->assertJsonPath('data.submission.score', 2);

        $this->start($quiz)->assertStatus(409)->assertJsonPath('message', 'You already submitted this quiz.');
        $this->save($quiz, [0, 0])->assertStatus(409);
        // Sending it again changes nothing.
        $this->submit($quiz, [0, 0])->assertCreated()->assertJsonPath('data.score', 2);
        $this->assertSame(1, Submission::count());
    }

    public function test_a_quiz_of_90_minutes(): void
    {
        $quiz = $this->quiz([...self::CHOICE, 'time_limit' => 90]);
        $this->start($quiz)->assertJsonPath('data.seconds_left', 5400);
        $this->save($quiz, [1, null])->assertOk();
        $this->travel(89)->minutes();
        $this->artisan('quizzes:submit-expired')->expectsOutput('Submitted 0 quizzes.')->assertSuccessful();
        $this->submit($quiz, [1, 0])->assertCreated()->assertJsonPath('data.score', 2);
    }

    public function test_the_browser_has_a_moment_to_submit(): void
    {
        $quiz = $this->quiz();
        $end = now()->addMinutes(3)->toISOString();
        $this->start($quiz);
        $this->actingAs($this->ben);
        $this->start($quiz);
        $this->save($quiz, [1, null])->assertOk();

        // The last answers arrive just in time.
        $this->travel(195)->seconds();
        $this->artisan('quizzes:submit-expired')->expectsOutput('Submitted 0 quizzes.');
        $this->start($quiz)->assertOk()->assertJsonPath('data.seconds_left', 0);
        $this->actingAs($this->ana);
        $this->save($quiz, [1, null])->assertOk()->assertJsonPath('data.seconds_left', 0);
        $this->submit($quiz, [1, 0])->assertCreated()->assertJsonPath('data.score', 2)->assertJsonPath('data.submitted_at', $end);

        // Too late: only what was saved counts.
        $this->travel(1)->seconds();
        $this->actingAs($this->ben);
        $this->submit($quiz, [1, 0])->assertCreated()->assertJsonPath('data.score', 1)->assertJsonPath('data.submitted_at', $end)
            ->assertJsonPath('data.quiz_result.0.is_correct', true)->assertJsonPath('data.quiz_result.1.answer', null);
        $this->assertSame(0, QuizAttempt::count());
    }

    public function test_coming_back_too_late(): void
    {
        $over = 'Your time is over, and your answers were submitted.';
        $calls = [
            fn (array $quiz) => $this->start($quiz)->assertStatus(409)->assertJsonPath('message', $over),
            fn (array $quiz) => $this->save($quiz, [1, 0])->assertStatus(409)->assertJsonPath('message', $over),
            fn (array $quiz) => $this->getJson("/api/activities/{$quiz['uuid']}")->assertOk()->assertJsonPath('data.submission.score', 1)->assertJsonPath('data.quiz.attempt', null),
            fn () => $this->getJson("/api/courses/{$this->course->uuid}")->assertOk()->assertJsonPath('data.activities.3.submission.score', 1),
            // The scheduled command was faster than the browser.
            function (array $quiz) {
                $this->artisan('quizzes:submit-expired')->expectsOutput('Submitted 1 quizzes.');
                $this->submit($quiz, [1, 0])->assertCreated()->assertJsonPath('data.score', 1);
            },
        ];
        foreach ($calls as $index => $call) {
            $quiz = $this->quiz();
            $end = now()->addMinutes(3)->toISOString();
            $this->start($quiz)->assertOk();
            $this->save($quiz, [1, null])->assertOk();
            $this->travel(10)->minutes();
            $call($quiz);
            $this->assertSame([$index + 1, 0], [Submission::count(), QuizAttempt::count()]);
            $this->assertSame($end, Submission::latest('id')->first()->submitted_at->toISOString());
        }
    }

    public function test_the_command_submits_for_students_who_closed_the_browser(): void
    {
        $quiz = $this->quiz();
        $end = now()->addMinutes(3)->toISOString();
        $this->start($quiz);
        $this->save($quiz, [1, 0])->assertOk();
        $this->actingAs($this->ben);
        $this->start($quiz);

        // By then the due date is over, the class doesn't have the quiz anymore, and the term is closed.
        $this->travel(2)->days();
        DB::table('class_activities')->update(['given_at' => null, 'allow_late' => false]);
        $this->term()->update(['is_open' => false]);
        $this->artisan('quizzes:submit-expired')->expectsOutput('Submitted 2 quizzes.')->assertSuccessful();
        $this->artisan('quizzes:submit-expired')->expectsOutput('Submitted 0 quizzes.')->assertSuccessful();
        $this->assertSame([2.0, $end], $this->work($this->ana));
        // Nothing saved is no answer, not an error.
        $this->assertSame([0.0, $end], $this->work($this->ben));
        $this->assertNotNull(Submission::first()->graded_at);
    }

    public function test_one_that_fails_does_not_stop_the_others(): void
    {
        Exceptions::fake();
        $quiz = $this->quiz();
        $this->start($quiz);
        $this->actingAs($this->ben);
        $this->start($quiz);
        $this->travel(1)->hours();
        $isBroken = true;
        Submission::creating(function (Submission $submission) use (&$isBroken) {
            throw_if($isBroken && $submission->student_id === $this->ana->id, new RuntimeException('Broken'));
        });

        $this->artisan('quizzes:submit-expired')->expectsOutput('Submitted 1 quizzes.')->assertSuccessful();
        Exceptions::assertReported(fn (RuntimeException $error) => $error->getMessage() === 'Broken');
        $this->assertSame([$this->ben->id], Submission::pluck('student_id')->all());
        // Nothing new counts meanwhile, and it is tried again.
        $this->actingAs($this->ana);
        $this->save($quiz, [1, 0])->assertStatus(409);
        $isBroken = false;
        $this->artisan('quizzes:submit-expired')->expectsOutput('Submitted 1 quizzes.');
        $this->assertSame(0.0, $this->work($this->ana)[0]);
    }

    public function test_saved_answers_that_do_not_fit_stay_open(): void
    {
        foreach ([[self::CHOICE, 1, [7, -1, 'x', ['a'], null]], [self::MATCHING, 'Router', ['Gone', 5, ['a'], null]]] as [$kind, $right, $wrong]) {
            foreach ($wrong as $answer) {
                $quiz = $this->quiz($kind);
                $this->start($quiz)->assertOk();
                QuizAttempt::sole()->update(['answers' => [...$this->answers($quiz, [$right, $answer])['answers'], 'nonsense' => 1]]);
                $this->travel(5)->minutes();
                $this->artisan('quizzes:submit-expired')->expectsOutput('Submitted 1 quizzes.');
                $this->getJson("/api/activities/{$quiz['uuid']}")->assertJsonPath('data.submission.score', 1)->assertJsonPath('data.quiz.result.1.answer', null);
            }
        }
    }

    public function test_the_teacher_sees_expired_work(): void
    {
        $quiz = $this->quiz();
        $url = "/api/activities/{$quiz['uuid']}";
        $page = "/api/courses/{$this->course->uuid}";
        $this->start($quiz);
        $this->save($quiz, [1, null]);

        // While someone answers it, the questions and the highest score stay the same. The time limit counts for new starts.
        $this->actingAs($this->teacher)->getJson("{$url}/submissions")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($page)->assertJsonPath('data.activities.0.quiz.is_answered', true)->assertJsonPath('data.activities.0.submissions_count', 0)
            ->assertJsonPath('data.activities.0.quiz.questions_count', 2)->assertJsonPath('data.activities.0.quiz.questions.0.right', 1)->assertJsonMissingPath('data.activities.0.quiz.attempt');
        $this->putJson($url, ['questions' => [self::CHOICE['questions'][0]]])->assertJsonValidationErrors('questions');
        $this->putJson($url, ['max_score' => 5])->assertJsonValidationErrors('max_score');
        $this->putJson($url, ['time_limit' => 60, 'questions' => self::CHOICE['questions'], 'max_score' => 2])->assertOk()->assertJsonPath('data.time_limit', 60);
        $this->actingAs($this->ana);
        $this->start($quiz)->assertJsonPath('data.seconds_left', 180);
        $this->actingAs($this->ben);
        $this->start($quiz)->assertJsonPath('data.seconds_left', 3600);

        $this->travel(4)->minutes();
        $this->actingAs($this->teacher)->getJson("{$url}/submissions")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.score', 1)->assertJsonPath('data.0.student.uuid', $this->ana->uuid);
        $this->travel(1)->hours();
        $this->getJson($page)->assertJsonPath('data.activities.0.submissions_count', 2)->assertJsonPath('data.activities.0.graded_count', 2);
    }

    public function test_changing_the_limit_while_someone_answers(): void
    {
        $quiz = $this->quiz();
        $this->start($quiz);
        $this->actingAs($this->teacher)->putJson("/api/activities/{$quiz['uuid']}", ['time_limit' => null])->assertOk()->assertJsonPath('data.time_limit', null);

        // Who started keeps their time. The others have no limit.
        $this->actingAs($this->ana)->getJson("/api/activities/{$quiz['uuid']}")->assertJsonPath('data.quiz.attempt.seconds_left', 180);
        $this->travel(4)->minutes();
        $this->submit($quiz, [1, 0])->assertCreated()->assertJsonPath('data.score', 0);
        $this->actingAs($this->ben)->getJson("/api/activities/{$quiz['uuid']}")->assertJsonCount(2, 'data.quiz.questions')->assertJsonMissingPath('data.quiz.attempt');
        $this->start($quiz)->assertStatus(422);
        $this->submit($quiz, [1, 0])->assertCreated()->assertJsonPath('data.score', 2);
    }

    public function test_the_due_date_ends_it_when_late_work_is_not_accepted(): void
    {
        $due = now()->addMinutes(2)->toISOString();
        $strict = $this->quiz([...self::CHOICE, 'due_at' => $due, 'allow_late' => false]);
        $late = $this->quiz([...self::CHOICE, 'due_at' => $due, 'allow_late' => true]);

        $this->start($strict)->assertOk()->assertJsonPath('data.ends_at', $due)->assertJsonPath('data.seconds_left', 120);
        $this->start($late)->assertOk()->assertJsonPath('data.seconds_left', 180);
        // The due date is over, but the last answers still arrive in time.
        $this->travel(130)->seconds();
        $this->submit($strict, [1, 0])->assertCreated()->assertJsonPath('data.score', 2)->assertJsonPath('data.submitted_at', $due);
        $this->actingAs($this->ben);
        $this->start($strict)->assertStatus(422)->assertJsonPath('message', 'The due date is over, and late work is not accepted.');
        $this->start($late)->assertOk()->assertJsonPath('data.seconds_left', 180);
    }

    public function test_it_must_be_started(): void
    {
        $quiz = $this->quiz();
        $this->submit($quiz, [1, 0])->assertStatus(409)->assertJsonPath('message', 'Start this quiz first.');
        $this->save($quiz, [1, 0])->assertStatus(409);
        $this->assertSame(0, Submission::count());

        // Without a limit, there is nothing to start.
        $free = $this->quiz([...self::CHOICE, 'time_limit' => null]);
        $lab = $this->activity($this->course, ['title' => 'Lab', 'due_at' => now()->addDay()]);
        $this->start($free)->assertStatus(422);
        $this->postJson("/api/activities/{$lab->uuid}/quiz/start")->assertStatus(422);
        $this->putJson("/api/activities/{$lab->uuid}/quiz/answers", ['answers' => []])->assertStatus(409);
        $this->getJson("/api/activities/{$free['uuid']}")->assertJsonCount(2, 'data.quiz.questions')->assertJsonPath('data.quiz.questions_count', 2)->assertJsonMissingPath('data.quiz.attempt');
        $this->submit($free, [1, 0])->assertCreated()->assertJsonPath('data.score', 2);
        $this->submit($free, [1, 0])->assertStatus(409);

        $this->start($quiz)->assertOk();
        $this->save($quiz, [3, null])->assertJsonValidationErrors('answers');
        $this->save($quiz, ['x', null])->assertStatus(422);
        $this->putJson("/api/activities/{$quiz['uuid']}/quiz/answers", ['answers' => ['nonsense' => 1]])->assertJsonValidationErrors('answers');
        $this->putJson("/api/activities/{$quiz['uuid']}/quiz/answers")->assertJsonValidationErrors('answers');
        $this->assertSame([], QuizAttempt::sole()->answers);
    }

    public function test_the_questions_stay_secret_until_starting(): void
    {
        // As on the live server: errors come without the code around them.
        config(['app.debug' => false]);
        $quizzes = [$this->quiz(), $this->quiz(self::MATCHING)];
        $pages = ["/api/courses/{$this->course->uuid}", '/api/courses', '/api/activities', '/api/activities/overdue', '/api/notifications', '/api/calendar?from='.now()->toDateString().'&to='.now()->addDays(3)->toDateString(),
            ...array_map(fn (array $quiz) => "/api/activities/{$quiz['uuid']}", $quizzes)];
        $hides = function (TestResponse $response, array $secrets, string $page): void {
            foreach ($secrets as $secret) {
                $this->assertStringNotContainsString($secret, $response->getContent(), $page);
            }
        };
        $questions = ['Two plus two', 'Three plus three', 'choices', 'Joins', 'Router', 'Switch', 'Zebra', ...array_column([...$quizzes[0]['quiz']['questions'], ...$quizzes[1]['quiz']['questions']], 'uuid')];
        $answers = ['"answer"', '"right"', 'right_answer', 'is_correct', 'extra_answers', 'is_answered', '"result"'];

        foreach ($pages as $page) {
            $hides($this->getJson($page)->assertOk(), [...$questions, ...$answers], $page);
        }
        $this->getJson("/api/activities/{$quizzes[1]['uuid']}")->assertJsonPath('data.quiz.answers', [])->assertJsonPath('data.quiz.questions_count', 2);
        foreach ($quizzes as $quiz) {
            $wrong = ['answers' => ['nonsense' => $quiz['type'] === 'matching' ? 'x' : 9]];
            $hides($this->postJson("/api/activities/{$quiz['uuid']}/quiz", $wrong)->assertStatus(409), $questions, 'submit');
            $hides($this->putJson("/api/activities/{$quiz['uuid']}/quiz/answers", $wrong)->assertStatus(409), $questions, 'save');
        }

        // Then they get the questions, but not which answers are right.
        foreach ($quizzes as $quiz) {
            $hides($this->start($quiz)->assertOk()->assertJsonCount(2, 'data.quiz.questions'), $answers, 'start');
            $hides($this->save($quiz, [null, null])->assertOk(), [...$questions, ...$answers], 'save');
        }
        foreach ($pages as $page) {
            $hides($this->getJson($page)->assertOk(), $answers, $page);
        }
        // Starting shows nothing to the others.
        $this->actingAs($this->ben);
        foreach ($pages as $page) {
            $hides($this->getJson($page)->assertOk(), [...$questions, ...$answers], $page);
        }
    }

    public function test_only_students_of_the_class(): void
    {
        $quiz = $this->quiz();
        $other = User::factory()->student()->create();
        $this->classOf($this->course, User::factory()->teacher()->create(), [$other]);

        foreach ([$other, User::factory()->student()->create(), $this->teacher, User::factory()->admin()->create()] as $user) {
            $this->actingAs($user);
            $this->start($quiz)->assertForbidden();
            $this->save($quiz, [1, 0])->assertForbidden();
            $this->submit($quiz, [1, 0])->assertForbidden();
        }
        $this->term()->update(['is_open' => false]);
        $this->actingAs($this->ana);
        $this->start($quiz)->assertStatus(422);
        $this->assertSame(0, QuizAttempt::count());
    }

    public function test_matching_quizzes(): void
    {
        $quiz = $this->quiz(self::MATCHING);
        $this->start($quiz)->assertOk()->assertJsonPath('data.quiz.answers', ['Router', 'Switch', 'Zebra']);
        $this->save($quiz, ['Router', 'Router'])->assertJsonValidationErrors('answers');
        $this->save($quiz, ['Router', 'Zebra'])->assertOk();
        $this->start($quiz)->assertJsonPath('data.answers', array_combine(array_column($quiz['quiz']['questions'], 'uuid'), ['Router', 'Zebra']));
        $this->travel(4)->minutes();
        $this->submit($quiz, ['Router', 'Switch'])->assertCreated()->assertJsonPath('data.score', 1)->assertJsonPath('data.quiz_result.1.answer', 'Zebra');
    }

    public function test_time_limits(): void
    {
        $this->actingAs($this->teacher);
        $url = "/api/courses/{$this->course->uuid}/activities";
        foreach ([0, 1441, -5, 'abc', 1.5] as $limit) {
            $this->postJson($url, $this->body([...self::CHOICE, 'time_limit' => $limit]))->assertJsonValidationErrors('time_limit');
        }
        foreach ([null, 1, 1440] as $limit) {
            $this->postJson($url, $this->body([...self::CHOICE, 'time_limit' => $limit]))->assertCreated()->assertJsonPath('data.time_limit', $limit);
        }
        $handout = $this->postJson($url, $this->body(['type' => 'handout', 'title' => 'Read', 'instructions' => 'Text', 'due_at' => null, 'time_limit' => 5]))->assertCreated()->assertJsonPath('data.time_limit', null)->json('data.uuid');
        $this->assertNull(Activity::firstWhere('uuid', $handout)->time_limit);
    }

    public function test_opening_a_page_costs_one_small_query(): void
    {
        $quiz = $this->quiz();
        $this->start($quiz);
        $this->actingAs($this->ben);
        $this->start($quiz);
        $this->travel(5)->minutes();

        // Only their own.
        $this->actingAs($this->ana)->getJson("/api/courses/{$this->course->uuid}")->assertOk();
        $this->assertSame([$this->ana->id], Submission::pluck('student_id')->all());
        // Only of this course.
        $other = $this->course($this->teacher, [$this->ana], 'Cooking');
        $this->actingAs($this->teacher)->getJson("/api/courses/{$other->uuid}")->assertOk();
        $this->assertSame(1, QuizAttempt::count());

        DB::enableQueryLog();
        $this->actingAs($this->ana)->getJson("/api/courses/{$this->course->uuid}")->assertOk();
        $this->assertCount(1, array_filter(DB::getQueryLog(), fn (array $query) => str_contains($query['query'], '"ends_at" <')));
        $this->assertEmpty(array_filter(DB::getQueryLog(), fn (array $query) => str_contains($query['query'], 'for update')));
    }
}

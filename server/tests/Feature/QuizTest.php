<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Course;
use App\Models\QuizChoice;
use App\Models\QuizQuestion;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Quizzes are set up beforehand and graded as soon as a student submits them. There are two kinds: matching and multiple choice. */
class QuizTest extends TestCase
{
    private const JSON = ['Accept' => 'application/json'];

    private const MATCHING = [
        'type' => 'matching', 'title' => 'Devices',
        'questions' => [['question' => 'Joins networks', 'answer' => 'Router'], ['question' => 'Joins computers', 'answer' => 'Switch'], ['question' => 'Also joins computers', 'answer' => 'Switch']],
        'extra_answers' => ['Zebra', 'Apple'],
    ];

    private const CHOICE = [
        'type' => 'multiple_choice', 'title' => 'Numbers',
        'questions' => [['question' => 'Two plus two', 'choices' => ['3', '4', '5'], 'right' => 1], ['question' => 'Three plus three', 'choices' => ['6', '7'], 'right' => 0]],
    ];

    private User $teacher;

    private User $ana;

    private User $ben;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->teacher = User::factory()->teacher()->create();
        [$this->ana, $this->ben] = User::factory()->student()->count(2)->create();
        $this->course = $this->course($this->teacher, [$this->ana, $this->ben]);
        $this->course->lessons()->create(['title' => 'One', 'position' => 1]);
    }

    private function body(array $quiz): array
    {
        return ['lesson_uuid' => $this->course->lessons()->value('uuid'), 'class_uuid' => $this->firstClass($this->course)->uuid, 'due_at' => now()->addDay()->toISOString(), ...$quiz];
    }

    /** Added by the teacher. */
    private function quiz(array $quiz): array
    {
        return $this->actingAs($this->teacher)->postJson("/api/courses/{$this->course->uuid}/activities", $this->body($quiz))->assertCreated()->json('data');
    }

    /** @param  array<string|int|null>  $answers  In the order of the questions. */
    private function answers(array $quiz, array $answers): array
    {
        return ['answers' => array_combine(array_column($quiz['quiz']['questions'], 'uuid'), $answers)];
    }

    public function test_teachers_set_up_both_kinds(): void
    {
        $url = "/api/courses/{$this->course->uuid}/activities";
        $this->actingAs($this->teacher);

        $this->postJson($url, $this->body(self::MATCHING))->assertCreated()->assertJsonPath('data.max_score', 3)
            ->assertJsonPath('data.quiz.questions.0.answer', 'Router')->assertJsonPath('data.quiz.extra_answers', ['Zebra', 'Apple']);
        $this->postJson($url, $this->body([...self::CHOICE, 'max_score' => 10]))->assertCreated()->assertJsonPath('data.max_score', 10)
            ->assertJsonPath('data.quiz.questions.0.choices', ['3', '4', '5'])->assertJsonPath('data.quiz.questions.0.right', 1)->assertJsonMissingPath('data.quiz.extra_answers');
        // Sent as a form, everything is text. A quiz has no file.
        $form = ['questions' => [['question' => 'One', 'choices' => ['1', '2'], 'right' => '1']]];
        $pdf = UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n%%EOF\n");
        $this->post($url, $this->body([...self::CHOICE, ...$form]), self::JSON)->assertCreated()->assertJsonPath('data.quiz.questions.0.right', 1);
        foreach ([self::CHOICE, self::MATCHING] as $quiz) {
            $this->post($url, $this->body([...$quiz, 'file' => $pdf]), self::JSON)->assertJsonValidationErrors(['file' => 'A quiz has questions instead of a file.']);
        }

        $wrong = fn (array $quiz, array $changes, string $field, ?string $message = null) => $this->postJson($url, $this->body([...$quiz, ...$changes]))
            ->assertJsonValidationErrors($message ? [$field => $message] : $field);
        $wrong(self::MATCHING, ['questions' => []], 'questions', 'Add at least one question.');
        $wrong(self::MATCHING, ['questions' => array_fill(0, 51, self::MATCHING['questions'][0])], 'questions', 'Add up to 50 questions.');
        $wrong(self::MATCHING, ['questions' => [['question' => '', 'answer' => '']]], 'questions.0.question', 'Enter the question.');
        $wrong(self::MATCHING, ['questions' => [['question' => 'A', 'answer' => '']]], 'questions.0.answer', 'Enter the right answer.');
        $wrong(self::MATCHING, ['extra_answers' => ['Zebra', 'Router']], 'extra_answers.1', 'This is the right answer of a question.');
        $wrong(self::MATCHING, ['extra_answers' => array_fill(0, 21, 'x')], 'extra_answers');
        $wrong(self::MATCHING, ['due_at' => null], 'due_at');
        $choices = fn (array $question) => ['questions' => [['question' => 'A', 'choices' => ['1', '2'], 'right' => 0, ...$question]]];
        $wrong(self::CHOICE, $choices(['choices' => ['1']]), 'questions.0.choices', 'Add at least 2 choices.');
        $wrong(self::CHOICE, $choices(['choices' => range(1, 7)]), 'questions.0.choices', 'Add up to 6 choices.');
        $wrong(self::CHOICE, $choices(['choices' => ['1', '']]), 'questions.0.choices.1', 'Enter the choice, or remove this row.');
        $wrong(self::CHOICE, $choices(['choices' => ['1', '1']]), 'questions.0.choices.1', 'This choice is there twice.');
        $wrong(self::CHOICE, $choices(['right' => null]), 'questions.0.right', 'Mark the right answer.');
        $wrong(self::CHOICE, $choices(['right' => 2]), 'questions.0.right', 'Mark the right answer.');
        $this->assertSame(3, Activity::count());
    }

    public function test_changing_a_quiz(): void
    {
        $quiz = $this->quiz(self::MATCHING);
        $url = "/api/activities/{$quiz['uuid']}";

        // What isn't sent stays the same.
        $this->putJson($url, ['title' => 'Later'])->assertOk()->assertJsonPath('data.quiz.questions', $quiz['quiz']['questions']);
        $this->putJson($url, ['extra_answers' => ['Router']])->assertJsonValidationErrors('extra_answers.0');
        $this->putJson($url, ['extra_answers' => null])->assertOk()->assertJsonPath('data.quiz.extra_answers', [])->assertJsonCount(3, 'data.quiz.questions');
        $this->putJson($url, ['questions' => [self::MATCHING['questions'][1]], 'max_score' => null])->assertOk()->assertJsonCount(1, 'data.quiz.questions')->assertJsonPath('data.max_score', 1);
        foreach (['multiple_choice', 'activity'] as $type) {
            $this->putJson($url, ['type' => $type])->assertJsonValidationErrors('type');
        }
        $this->putJson("/api/activities/{$this->activity($this->course, ['title' => 'Lab', 'due_at' => now()])->uuid}", ['type' => 'matching'])->assertJsonValidationErrors('type');

        $this->actingAs($this->ana)->postJson("{$url}/quiz", ['answers' => []])->assertCreated()->assertJsonPath('data.score', 0);
        $locked = "Students already answered this quiz, so its questions and answers can't change anymore.";
        $this->actingAs($this->teacher)->putJson($url, ['extra_answers' => ['New']])->assertJsonPath('errors.questions.0', $locked);
        $this->putJson($url, ['max_score' => 5])->assertJsonValidationErrors('max_score');
        $this->putJson($url, ['title' => 'Again', 'questions' => [self::MATCHING['questions'][1]], 'max_score' => 1, 'due_at' => now()->addDays(3)->toISOString()])->assertOk()->assertJsonPath('data.title', 'Again');
        $this->getJson("/api/courses/{$this->course->uuid}")->assertJsonPath('data.activities.0.quiz.is_answered', true);

        $this->deleteJson($url)->assertNoContent();
        $this->assertSame([0, 0, 0], [QuizQuestion::count(), QuizChoice::count(), DB::table('quiz_answers')->count()]);
    }

    public function test_the_right_answers_stay_secret_until_submitting(): void
    {
        $matching = $this->quiz(self::MATCHING);
        $choice = $this->quiz(self::CHOICE);
        $pages = ["/api/courses/{$this->course->uuid}", "/api/activities/{$matching['uuid']}", "/api/activities/{$choice['uuid']}", '/api/activities', '/api/calendar?from='.now()->toDateString().'&to='.now()->addDays(3)->toDateString(), '/api/notifications'];

        $this->actingAs($this->ana);
        foreach ($pages as $page) {
            $json = $this->getJson($page)->assertOk()->getContent();
            foreach (['"answer"', '"right"', 'right_answer', 'is_correct', 'extra_answers', 'is_answered', '"result"'] as $secret) {
                $this->assertStringNotContainsString($secret, $json, $page);
            }
        }
        $this->getJson($pages[1])->assertJsonPath('data.quiz.answers', ['Apple', 'Router', 'Switch', 'Switch', 'Zebra'])->assertJsonPath('data.quiz.questions.0', ['uuid' => $matching['quiz']['questions'][0]['uuid'], 'question' => 'Joins networks']);
        $this->getJson($pages[2])->assertJsonPath('data.quiz.questions.0', ['uuid' => $choice['quiz']['questions'][0]['uuid'], 'question' => 'Two plus two', 'choices' => ['3', '4', '5']]);
        $this->getJson("/api/activities/{$matching['uuid']}/submissions")->assertForbidden();

        // What one student did says nothing to another one.
        $this->postJson("/api/activities/{$choice['uuid']}/quiz", $this->answers($choice, [1, 1]))->assertCreated();
        $this->getJson($pages[2])->assertJsonPath('data.quiz.result.1.right_answer', '6');
        $this->actingAs($this->ben)->getJson($pages[2])->assertJsonMissingPath('data.quiz.result')->assertJsonPath('data.submission', null);
    }

    public function test_submitting_grades_right_away(): void
    {
        $matching = $this->quiz([...self::MATCHING, 'max_score' => 10]);
        $choice = $this->quiz(self::CHOICE);
        $url = "/api/activities/{$matching['uuid']}/quiz";
        $file = ['file' => UploadedFile::fake()->createWithContent('a.txt', 'a')];
        $lab = $this->activity($this->course, ['title' => 'Lab', 'due_at' => now()->addDay()]);

        $this->postJson($url, ['answers' => []])->assertForbidden();
        $this->actingAs($this->ana)->postJson($url)->assertJsonValidationErrors('answers');
        foreach ([['Something', null, null], ['Router', 'Router', null], ['Switch', 'Switch', 'Switch']] as $answers) {
            $this->postJson($url, $this->answers($matching, $answers))->assertJsonValidationErrors('answers');
        }
        $this->postJson($url, ['answers' => ['nonsense' => 'Router']])->assertJsonValidationErrors('answers');
        $this->postJson("/api/activities/{$choice['uuid']}/quiz", $this->answers($choice, [3, null]))->assertJsonValidationErrors('answers');
        $this->postJson("/api/activities/{$choice['uuid']}/quiz", $this->answers($choice, ['4', 'x']))->assertStatus(422);
        $this->postJson("/api/activities/{$matching['uuid']}/submissions", $file)->assertStatus(422);
        $this->postJson("/api/activities/{$matching['uuid']}/finish")->assertStatus(422);
        $this->postJson("/api/activities/{$lab->uuid}/quiz", ['answers' => []])->assertStatus(422);

        // The same right answer twice is right in both places.
        $result = $this->postJson($url, $this->answers($matching, ['Zebra', 'Switch', 'Switch']))->assertCreated()->assertJsonPath('data.score', 6.67)->assertJsonPath('data.file', null)->json('data.quiz_result');
        $this->assertSame(['question_uuid' => $matching['quiz']['questions'][0]['uuid'], 'answer' => 'Zebra', 'is_correct' => false, 'right_answer' => 'Router'], $result[0]);
        $this->assertSame([false, true, true], array_column($result, 'is_correct'));
        $this->postJson($url, $this->answers($matching, ['Router', 'Switch', 'Switch']))->assertStatus(409);
        $this->postJson("/api/activities/{$choice['uuid']}/quiz", $this->answers($choice, [1, null]))->assertCreated()->assertJsonPath('data.score', 1)
            ->assertJsonPath('data.quiz_result.0.answer', '4')->assertJsonPath('data.quiz_result.1', ['question_uuid' => $choice['quiz']['questions'][1]['uuid'], 'answer' => null, 'is_correct' => false, 'right_answer' => '6']);
        $this->getJson("/api/courses/{$this->course->uuid}")->assertJsonPath('data.activities.0.quiz.result', $result)->assertJsonPath('data.activities.0.submission.score', 6.67)->assertJsonPath('data.lessons.0.parts_done', 2);
        $this->getJson('/api/activities')->assertJsonCount(1, 'data');

        // Its teacher sees the answers, and may change the score.
        $work = $this->actingAs($this->teacher)->getJson("/api/activities/{$matching['uuid']}/submissions")->assertJsonPath('data.0.quiz_result', $result)->json('data.0.uuid');
        $this->patchJson("/api/submissions/{$work}", ['score' => 8, 'feedback' => 'Almost'])->assertOk()->assertJsonPath('data.score', 8)->assertJsonPath('data.quiz_result', $result);
        $this->artisan('files:prune')->assertSuccessful();
    }

    public function test_due_dates_and_closed_terms(): void
    {
        $quiz = $this->quiz([...self::CHOICE, 'due_at' => now()->subHour()->toISOString(), 'allow_late' => false]);
        $url = "/api/activities/{$quiz['uuid']}/quiz";

        $this->actingAs($this->ana)->postJson($url, ['answers' => []])->assertStatus(422)->assertJsonPath('message', 'The due date is over, and late work is not accepted.');
        $this->actingAs($this->teacher)->putJson("/api/activities/{$quiz['uuid']}", ['allow_late' => true, 'class_uuid' => $this->firstClass($this->course)->uuid])->assertOk();
        $this->term()->update(['is_open' => false]);
        $this->actingAs($this->ana)->postJson($url, ['answers' => []])->assertStatus(422);
        $this->term()->update(['is_open' => true]);
        $this->postJson($url, ['answers' => []])->assertCreated();
        $this->actingAs(User::factory()->student()->create())->postJson($url, ['answers' => []])->assertForbidden();
    }

    public function test_more_quizzes_need_no_more_queries(): void
    {
        $count = function (): int {
            $this->actingAs($this->ana);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson("/api/courses/{$this->course->uuid}")->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $add = function (): void {
            foreach ([$this->quiz(self::MATCHING), $this->quiz(self::CHOICE)] as $quiz) {
                $this->actingAs($this->ana)->postJson("/api/activities/{$quiz['uuid']}/quiz", ['answers' => []])->assertCreated();
            }
        };
        $add();
        $before = $count();
        $add();
        $this->assertSame($before, $count());
    }
}

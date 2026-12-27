<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Course;
use App\Models\File;
use App\Models\QuizChoice;
use App\Models\School;
use App\Models\Submission;
use App\Models\SubmissionDraft;
use App\Models\SubmissionVersion;
use App\Models\User;
use App\Repository\ActivityRepository;
use App\Service\SubmissionService;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Students can submit more than one work, up to a limit, and save a file to submit it later. */
class SubmissionTest extends TestCase
{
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
    }

    private function lab(array $data = []): Activity
    {
        return $this->activity($this->course, ['type' => 'laboratory', 'title' => 'Lab', 'max_score' => 50, 'due_at' => now()->addDay(), ...$data]);
    }

    private function url(Activity $activity, string $rest = ''): string
    {
        return "/api/activities/{$activity->uuid}{$rest}";
    }

    private function work(string $name = 'Work.pdf', array $more = []): array
    {
        return ['file' => UploadedFile::fake()->createWithContent($name, $name), ...$more];
    }

    private function later(string $name = 'Later.pdf'): array
    {
        return $this->work($name, ['later' => '1']);
    }

    public function test_students_submit_again_up_to_the_limit(): void
    {
        $lab = $this->lab();
        $first = $this->actingAs($this->ana)->postJson($this->url($lab, '/submissions'), $this->work('One.pdf'))->assertCreated()
            ->assertJsonPath('data.number', 1)->assertJsonPath('data.earlier', [])->json('data');
        $this->travel(1)->hours();
        $second = $this->postJson($this->url($lab, '/submissions'), $this->work('Two.pdf'))->assertCreated()
            ->assertJsonPath('data.uuid', $first['uuid'])->assertJsonPath('data.number', 2)->assertJsonPath('data.file.name', 'Two.pdf')->assertJsonCount(1, 'data.earlier')
            ->assertJsonPath('data.earlier.0', ['number' => 1, 'submitted_at' => $first['submitted_at'], 'score' => null, 'feedback' => null, 'graded_at' => null, 'file' => $first['file']])->json('data');
        $this->assertNotSame($first['submitted_at'], $second['submitted_at']);

        $this->assertStringContainsString('only 2 are allowed', $this->postJson($this->url($lab, '/submissions'), $this->work())->assertStatus(409)->json('message'));
        $this->postJson($this->url($lab, '/submissions'), $this->later())->assertStatus(409);
        $this->assertSame([1, 1, 0, 2], [Submission::count(), SubmissionVersion::count(), SubmissionDraft::count(), File::count()]);

        // The section, the course and the calendar all show it.
        $this->getJson($this->url($lab))->assertJsonPath('data.max_submissions', 2)->assertJsonPath('data.submission', $second)->assertJsonPath('data.draft', null);
        $this->getJson("/api/courses/{$this->course->uuid}")->assertJsonPath('data.activities.0.submission.earlier.0.file.name', 'One.pdf');
        $this->getJson('/api/calendar?from='.now()->toDateString().'&to='.now()->addDays(3)->toDateString())->assertOk()
            ->assertJsonPath('data.0.submission.file.name', 'Two.pdf')->assertJsonMissingPath('data.0.submission.earlier');

        // A higher limit helps at once.
        $this->actingAs($this->teacher)->putJson($this->url($lab), ['max_submissions' => 3])->assertOk();
        $this->actingAs($this->ana)->postJson($this->url($lab, '/submissions'), $this->work('Three.pdf'))->assertCreated()
            ->assertJsonPath('data.number', 3)->assertJsonPath('data.earlier.0.file.name', 'Two.pdf')->assertJsonPath('data.earlier.1.file.name', 'One.pdf');
        // A lower one takes nothing away.
        $this->actingAs($this->teacher)->putJson($this->url($lab), ['max_submissions' => 1])->assertOk();
        $this->actingAs($this->ana)->getJson($this->url($lab))->assertJsonPath('data.submission.number', 3)->assertJsonCount(2, 'data.submission.earlier');
        $this->postJson($this->url($lab, '/submissions'), $this->work())->assertStatus(409);
    }

    public function test_a_limit_of_one_and_a_text_with_a_score_take_one_work(): void
    {
        $once = $this->lab(['max_submissions' => 1]);
        // The limit is only for activities, laboratory exercises and task performances.
        $text = $this->activity($this->course, ['type' => 'text', 'title' => 'Read', 'instructions' => 'Read', 'max_score' => 10, 'due_at' => now()->addDay(), 'max_submissions' => 5]);

        $this->actingAs($this->ana);
        foreach ([$once, $text] as $activity) {
            $this->getJson($this->url($activity))->assertJsonPath('data.max_submissions', 1);
            $this->postJson($this->url($activity, '/submissions'), $this->work())->assertCreated();
            foreach ([$this->work(), $this->later()] as $again) {
                $this->assertStringContainsString('only submit once', $this->postJson($this->url($activity, '/submissions'), $again)->assertStatus(409)->json('message'));
            }
        }
    }

    public function test_submitting_again_after_a_grade_keeps_that_grade(): void
    {
        $lab = $this->lab();
        $work = $this->actingAs($this->ana)->postJson($this->url($lab, '/submissions'), $this->work('One.pdf'))->json('data');
        $this->actingAs($this->teacher)->patchJson("/api/submissions/{$work['uuid']}", ['score' => 30, 'feedback' => 'Add a title.', 'number' => 1])->assertOk()
            ->assertJsonPath('data.score', 30)->assertJsonPath('data.number', 1)->assertJsonPath('data.earlier', [])->assertJsonPath('data.student.uuid', $this->ana->uuid);
        $this->getJson('/api/activities/to-grade')->assertJsonCount(0, 'data');

        $this->actingAs($this->ana)->postJson($this->url($lab, '/submissions'), $this->work('Two.pdf'))->assertCreated()
            ->assertJsonPath('data.score', null)->assertJsonPath('data.feedback', null)->assertJsonPath('data.graded_at', null)
            ->assertJsonPath('data.earlier.0.score', 30)->assertJsonPath('data.earlier.0.feedback', 'Add a title.');
        // Only the newest one counts.
        $this->getJson('/api/mastery')->assertJsonCount(0, 'data');

        // It waits for a grade again, and nobody grades it by looking at the old one.
        $this->actingAs($this->teacher)->getJson('/api/activities/to-grade')->assertJsonPath('data.0.waiting_count', 1);
        // The earlier grade must keep its meaning.
        $this->putJson($this->url($lab), ['max_score' => 29])->assertJsonValidationErrors('max_score');
        $sent = $this->ana->notifications()->count();
        $this->patchJson("/api/submissions/{$work['uuid']}", ['score' => 31, 'number' => 1])->assertStatus(409)
            ->assertJsonPath('message', 'The student submitted another work in the meantime. Refresh the page to see it.');
        $this->patchJson("/api/submissions/{$work['uuid']}", ['score' => 31, 'number' => 'two'])->assertJsonValidationErrors('number');
        $this->assertSame([null, $sent], [Submission::sole()->score, $this->ana->notifications()->count()]);

        $this->patchJson("/api/submissions/{$work['uuid']}", ['score' => 45, 'number' => 2])->assertOk()->assertJsonPath('data.score', 45)->assertJsonPath('data.earlier.0.score', 30);
        $this->getJson("/api/courses/{$this->course->uuid}")->assertJsonPath('data.activities.0.score_avg', 45)->assertJsonPath('data.activities.0.submissions_count', 1);
        // Work of more students at once, with everything they submitted before.
        $this->travel(1)->hours();
        $this->actingAs($this->ben)->postJson($this->url($lab, '/submissions'), $this->work())->assertCreated();
        $this->postJson($this->url($lab, '/submissions'), $this->work())->assertCreated();
        foreach ([$this->teacher, User::factory()->admin()->create()] as $person) {
            $this->actingAs($person)->getJson($this->url($lab, '/submissions'))->assertOk()->assertJsonCount(2, 'data')
                ->assertJsonPath('data.0.number', 2)->assertJsonPath('data.0.earlier.0.file.name', 'One.pdf')->assertJsonPath('data.1.number', 2);
        }
        // Without a number, the newest one is graded.
        $this->patchJson("/api/submissions/{$work['uuid']}", ['score' => 46])->assertOk()->assertJsonPath('data.score', 46);
    }

    public function test_a_saved_file_is_submitted_later(): void
    {
        $lab = $this->lab();
        $draft = $this->actingAs($this->ana)->postJson($this->url($lab, '/submissions'), $this->later('Plan.pdf'))->assertCreated()->assertJsonPath('data.file.name', 'Plan.pdf')->json('data');
        $this->assertSame(['file', 'saved_at'], array_keys($draft));
        $this->getJson($this->url($lab))->assertJsonPath('data.draft', $draft)->assertJsonPath('data.submission', null);
        $this->getJson("/api/courses/{$this->course->uuid}")->assertJsonPath('data.activities.0.draft', $draft);
        // Nothing is submitted yet, so it is still on the list of what is due.
        $this->getJson('/api/activities')->assertJsonCount(1, 'data');
        $this->getJson('/api/files?shelf=uploads')->assertJsonCount(0, 'data');

        foreach ([$this->work(), $this->later()] as $another) {
            $this->postJson($this->url($lab, '/submissions'), $another)->assertStatus(409)->assertJsonPath('message', 'You saved "Plan.pdf" to submit later. Submit it or remove it first.');
        }
        $this->assertSame(1, File::count());

        $this->travel(2)->hours();
        $sent = $this->postJson($this->url($lab, '/draft/submit'))->assertCreated()->assertJsonPath('data.file', $draft['file'])->assertJsonPath('data.number', 1)->json('data');
        $this->assertGreaterThan($draft['saved_at'], $sent['submitted_at']);
        $this->getJson($this->url($lab))->assertJsonPath('data.draft', null)->assertJsonPath('data.submission', $sent);
        // A second click finds nothing.
        $this->postJson($this->url($lab, '/draft/submit'))->assertStatus(409);
        $this->deleteJson($this->url($lab, '/draft'))->assertStatus(409);
        $this->assertSame([1, 0], [Submission::count(), SubmissionVersion::count()]);

        // The same for another work.
        $this->postJson($this->url($lab, '/submissions'), $this->later('Better.pdf'))->assertCreated();
        $this->getJson($this->url($lab))->assertJsonPath('data.draft.file.name', 'Better.pdf')->assertJsonPath('data.submission.number', 1);
        $this->postJson($this->url($lab, '/draft/submit'))->assertCreated()->assertJsonPath('data.number', 2)->assertJsonPath('data.earlier.0.file.name', 'Plan.pdf');
    }

    public function test_a_saved_file_can_be_removed(): void
    {
        $lab = $this->lab();
        $file = $this->actingAs($this->ana)->postJson($this->url($lab, '/submissions'), $this->later())->json('data.file.uuid');
        $path = File::sole()->path;
        $this->travel(3)->days();
        $this->artisan('files:prune');
        $this->disk('local')->assertExists($path);

        // Also when it is too late to submit it.
        app(ActivityRepository::class)->schedule($this->firstClass($this->course), $lab, ['given_at' => now(), 'due_at' => now()->subHour(), 'allow_late' => false]);
        $this->deleteJson($this->url($lab, '/draft'))->assertNoContent();
        $this->getJson($this->url($lab))->assertJsonPath('data.draft', null);
        $this->artisan('files:prune');
        $this->assertDatabaseHas('files', ['uuid' => $file]);
        $this->travel(2)->days();
        $this->artisan('files:prune');
        $this->assertSame(0, File::count());
        $this->disk('local')->assertMissing($path);
    }

    public function test_nobody_else_knows_about_a_saved_file(): void
    {
        $lab = $this->lab();
        $file = $this->actingAs($this->ana)->postJson($this->url($lab, '/submissions'), $this->later('Secret.pdf'))->json('data.file.uuid');
        $this->get("/api/files/{$file}/download")->assertOk();
        $class = $this->firstClass($this->course);

        foreach ([$this->teacher, User::factory()->admin()->create(), User::factory()->admin('school_admin')->create(), $this->ben] as $person) {
            $this->actingAs($person)->getJson("/api/files/{$file}/download")->assertForbidden();
            $this->putJson("/api/locker/{$file}")->assertForbidden();
            foreach ([$this->url($lab), "/api/courses/{$this->course->uuid}"] as $page) {
                $this->assertStringNotContainsString('Secret.pdf', $this->getJson($page)->assertOk()->getContent());
            }
            if ($person->isNot($this->ben)) {
                $this->getJson($this->url($lab))->assertJsonMissingPath('data.draft');
                $this->getJson($this->url($lab, '/submissions'))->assertOk()->assertJsonCount(0, 'data');
                $this->postJson($this->url($lab, '/draft/submit'))->assertForbidden();
                $this->deleteJson($this->url($lab, '/draft'))->assertForbidden();
            }
        }
        // A classmate only reaches their own, and there is none.
        $this->actingAs($this->ben)->getJson($this->url($lab))->assertJsonPath('data.draft', null);
        $this->postJson($this->url($lab, '/draft/submit'))->assertStatus(409);
        $this->deleteJson($this->url($lab, '/draft'))->assertStatus(409);
        $this->actingAs(User::factory()->student()->create())->postJson($this->url($lab, '/draft/submit'))->assertForbidden();
        $this->assertSame($this->ana->id, SubmissionDraft::sole()->student_id);

        // The teacher can take the section back without getting to know it. It is there again when they give it again.
        $give = "/api/classes/{$class->uuid}/activities/{$lab->uuid}";
        $this->actingAs($this->teacher)->putJson($give, ['is_given' => false])->assertOk();
        $this->actingAs($this->ana)->postJson($this->url($lab, '/draft/submit'))->assertForbidden();
        $this->actingAs($this->teacher)->putJson($give, ['is_given' => true])->assertOk();
        $this->actingAs($this->ana)->postJson($this->url($lab, '/draft/submit'))->assertCreated();
        $this->actingAs($this->teacher)->get("/api/files/{$file}/download")->assertOk();
        $this->putJson($give, ['is_given' => false])->assertJsonPath('errors.is_given.0', 'Students already submitted work for this, so they keep seeing it.');
    }

    public function test_files_of_earlier_work_stay(): void
    {
        $lab = $this->lab();
        $other = User::factory()->teacher()->create();
        $this->classOf($this->course, $other);
        $elsewhere = User::factory()->admin('school_admin')->inSchool(School::create(['name' => 'Far School', 'code' => 'FAR']))->create()->refresh();

        $one = $this->actingAs($this->ana)->postJson($this->url($lab, '/submissions'), $this->work('One.pdf'))->json('data');
        $this->travel(3)->days();
        $two = $this->postJson($this->url($lab, '/submissions'), $this->work('Two.pdf'))->json('data');
        $this->travel(3)->days();
        $this->artisan('files:prune');
        $this->assertSame(2, File::count());

        // On the shelf, each has the day it was submitted.
        $shelf = $this->getJson('/api/files?shelf=uploads')->assertJsonCount(2, 'data')->json('data');
        $this->assertSame(['Two.pdf', 'One.pdf'], array_column($shelf, 'name'));
        $this->assertSame([$two['submitted_at'], $one['submitted_at']], array_column($shelf, 'added_at'));
        $this->assertSame(['Welding', 'Welding'], array_column(array_column($shelf, 'course'), 'title'));
        $this->actingAs($this->ben)->getJson('/api/files?shelf=uploads')->assertJsonCount(0, 'data');

        $file = "/api/files/{$one['file']['uuid']}/download";
        foreach ([$this->ana, $this->teacher, User::factory()->admin()->create(), User::factory()->admin('school_admin')->create()] as $person) {
            $this->actingAs($person)->get($file)->assertOk();
        }
        foreach ([$this->ben, $other, $elsewhere, User::factory()->admin('school_registrar')->create(), User::factory()->createOne()] as $person) {
            $this->actingAs($person)->getJson($file)->assertForbidden();
        }
        // Kept in a locker, it still shows its course.
        $this->actingAs($this->ana)->putJson("/api/locker/{$one['file']['uuid']}")->assertNoContent();
        $this->getJson('/api/files?shelf=locker')->assertJsonPath('data.0.course.title', 'Welding');
        $this->deleteJson("/api/locker/{$one['file']['uuid']}")->assertNoContent();

        // Everything goes together with the section.
        $this->postJson($this->url($this->lab(['title' => 'Other']), '/submissions'), $this->later())->assertCreated();
        $this->actingAs($this->teacher);
        Activity::all()->each(fn (Activity $activity) => $this->deleteJson($this->url($activity))->assertNoContent());
        $this->assertSame([0, 0, 0], [Submission::count(), SubmissionVersion::count(), SubmissionDraft::count()]);
        $this->travel(2)->days();
        $this->artisan('files:prune');
        $this->assertSame(0, File::count());
    }

    public function test_nothing_is_submitted_after_the_due_date(): void
    {
        $lab = $this->lab(['allow_late' => false]);
        $this->actingAs($this->ana)->postJson($this->url($lab, '/submissions'), $this->later())->assertCreated();
        $this->travel(2)->days();

        $this->postJson($this->url($lab, '/draft/submit'))->assertStatus(422)->assertJsonPath('message', 'The due date is over, and late work is not accepted.');
        $this->assertSame([0, 1], [Submission::count(), SubmissionDraft::count()]);
        $this->actingAs($this->ben);
        foreach ([$this->work(), $this->later()] as $data) {
            $this->postJson($this->url($lab, '/submissions'), $data)->assertStatus(422);
        }
        // With late work it still works.
        app(ActivityRepository::class)->schedule($this->firstClass($this->course), $lab, ['given_at' => now(), 'due_at' => $lab->due_at, 'allow_late' => true]);
        $this->actingAs($this->ana)->postJson($this->url($lab, '/draft/submit'))->assertCreated();
    }

    public function test_a_saved_file_when_the_limit_or_the_type_changes(): void
    {
        $lab = $this->lab();
        $this->actingAs($this->ana)->postJson($this->url($lab, '/submissions'), $this->work())->assertCreated();
        $this->postJson($this->url($lab, '/submissions'), $this->later())->assertCreated();
        $this->actingAs($this->teacher)->putJson($this->url($lab), ['max_submissions' => 1])->assertOk();
        $this->actingAs($this->ana)->postJson($this->url($lab, '/draft/submit'))->assertStatus(409);
        $this->assertSame(1, SubmissionDraft::count());
        $this->deleteJson($this->url($lab, '/draft'))->assertNoContent();

        // A handout takes no work. The file is still there to remove.
        $other = $this->lab(['title' => 'Other']);
        $this->postJson($this->url($other, '/submissions'), $this->later())->assertCreated();
        $this->actingAs($this->teacher)->putJson($this->url($other), ['type' => 'handout', 'instructions' => 'Text'])->assertOk();
        $this->actingAs($this->ana)->postJson($this->url($other, '/draft/submit'))->assertStatus(422)->assertJsonPath('message', 'There is nothing to submit here.');
        $this->getJson($this->url($other))->assertOk()->assertJsonPath('data.draft.file.name', 'Later.pdf');
        $this->deleteJson($this->url($other, '/draft'))->assertNoContent();
    }

    public function test_leaving_or_changing_the_class_and_closing_the_term(): void
    {
        $lab = $this->lab();
        $first = $this->firstClass($this->course);
        $newTeacher = User::factory()->teacher()->create();
        $second = $this->classOf($this->course, $newTeacher);
        $one = $this->actingAs($this->ana)->postJson($this->url($lab, '/submissions'), $this->work('One.pdf'))->json('data');
        $this->postJson($this->url($lab, '/submissions'), $this->later())->assertCreated();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->deleteJson("/api/classes/{$first->uuid}/students/{$this->ana->uuid}")->assertNoContent();
        $this->actingAs($this->ana)->postJson($this->url($lab, '/draft/submit'))->assertForbidden();

        // In another class of the same term they go on where they were, once that class has the section.
        $this->actingAs($admin)->postJson("/api/classes/{$second->uuid}/students", ['student_uuids' => [$this->ana->uuid]])->assertOk();
        $this->actingAs($this->ana)->postJson($this->url($lab, '/draft/submit'))->assertForbidden();
        app(ActivityRepository::class)->schedule($second, $lab, ['given_at' => now(), 'due_at' => now()->addDay(), 'allow_late' => true]);
        $this->getJson($this->url($lab))->assertJsonPath('data.submission.number', 1)->assertJsonPath('data.draft.file.name', 'Later.pdf');
        $this->postJson($this->url($lab, '/draft/submit'))->assertCreated()->assertJsonPath('data.number', 2);
        $this->actingAs($newTeacher)->get("/api/files/{$one['file']['uuid']}/download")->assertOk();
        $this->actingAs($this->teacher)->getJson("/api/files/{$one['file']['uuid']}/download")->assertForbidden();

        // In a closed term nothing changes anymore.
        $this->actingAs($this->ana)->deleteJson($this->url($lab, '/draft'))->assertStatus(409);
        $other = $this->lab(['title' => 'Other']);
        $this->actingAs($this->ben)->postJson($this->url($other, '/submissions'), $this->later())->assertCreated();
        $this->term()->update(['is_open' => false]);
        foreach ([['POST', '/submissions'], ['POST', '/draft/submit'], ['DELETE', '/draft']] as [$method, $rest]) {
            $this->assertStringContainsString('is closed', $this->json($method, $this->url($other, $rest), $this->work())->assertStatus(422)->json('message'));
        }
        $this->getJson($this->url($other))->assertOk()->assertJsonPath('data.draft.file.name', 'Later.pdf');
    }

    public function test_a_new_term_starts_from_zero_and_an_empty_one_can_be_deleted(): void
    {
        $lab = $this->lab();
        $this->actingAs($this->ana)->postJson($this->url($lab, '/submissions'), $this->later('Old.pdf'))->assertCreated();
        $next = $this->term('2027-2028', '2027-06-01');
        $class = $this->classOf($this->course, $this->teacher, [$this->ana], $next);
        app(ActivityRepository::class)->schedule($class, $lab, ['given_at' => now(), 'due_at' => now()->addDay(), 'allow_late' => true]);

        // What they saved last time is not in the way.
        $this->getJson($this->url($lab))->assertJsonPath('data.draft', null);
        $this->deleteJson($this->url($lab, '/draft'))->assertStatus(409);
        $this->postJson($this->url($lab, '/submissions'), $this->work())->assertCreated();
        $this->assertSame(1, SubmissionDraft::count());

        // A saved file nobody can see doesn't keep the term.
        $term = $this->term();
        $this->actingAs(User::factory()->admin()->create())->deleteJson("/api/terms/{$next->uuid}")->assertStatus(422)->assertJsonPath('message', 'This term has classes, submitted work or comments. Close it instead, so everything is kept.');
        $old = $this->firstClass($this->course);
        $old->students()->detach();
        $this->deleteJson("/api/classes/{$old->uuid}")->assertNoContent();
        $this->deleteJson("/api/terms/{$term->uuid}")->assertNoContent();
        $this->assertSame(0, SubmissionDraft::count());
        $this->travel(2)->days();
        $this->artisan('files:prune');
        $this->assertSame(['Work.pdf'], File::pluck('name')->all());
    }

    public function test_teachers_choose_the_limit(): void
    {
        $module = $this->course->lessons()->create(['title' => 'One', 'position' => 1]);
        $url = "/api/courses/{$this->course->uuid}/activities";
        $data = ['title' => 'Lab', 'type' => 'laboratory', 'max_score' => 50, 'due_at' => now()->addDay()->toISOString(), 'lesson_uuid' => $module->uuid, 'class_uuid' => $this->firstClass($this->course)->uuid];
        $this->actingAs($this->teacher);

        $uuid = $this->postJson($url, $data)->assertCreated()->assertJsonPath('data.max_submissions', 2)->json('data.uuid');
        foreach (['activity' => 1, 'laboratory' => 5, 'task' => 10] as $type => $limit) {
            $this->postJson($url, [...$data, 'type' => $type, 'max_submissions' => $limit])->assertCreated()->assertJsonPath('data.max_submissions', $limit);
        }
        foreach ([0, 11, 1.5, 'many', null] as $wrong) {
            $this->postJson($url, [...$data, 'max_submissions' => $wrong])->assertJsonValidationErrors('max_submissions');
            $this->putJson("/api/activities/{$uuid}", ['max_submissions' => $wrong])->assertJsonValidationErrors('max_submissions');
        }
        $this->putJson("/api/activities/{$uuid}", ['max_submissions' => 4])->assertOk()->assertJsonPath('data.max_submissions', 4);
        $this->putJson("/api/activities/{$uuid}", ['title' => 'Renamed'])->assertOk()->assertJsonPath('data.max_submissions', 4);
        // Other sections have no limit to choose.
        $this->postJson($url, [...$data, 'type' => 'text', 'instructions' => 'Read', 'max_submissions' => 5])->assertCreated()->assertJsonPath('data.max_submissions', 1);
    }

    public function test_wrong_requests_are_refused(): void
    {
        $quiz = $this->lab(['type' => 'multiple_choice', 'title' => 'Quiz', 'max_score' => 2]);
        $lab = $this->lab();
        $this->actingAs($this->ana);

        foreach ([$this->work(), $this->later()] as $data) {
            $this->postJson($this->url($quiz, '/submissions'), $data)->assertStatus(422)->assertJsonPath('message', 'Answer the questions of this quiz instead of submitting a file.');
        }
        $this->postJson($this->url($quiz, '/draft/submit'))->assertStatus(409);
        $this->postJson($this->url($lab, '/submissions'), $this->work('Work.pdf', ['later' => 'maybe']))->assertJsonValidationErrors('later');
        $this->postJson($this->url($lab, '/submissions'), ['later' => true])->assertJsonValidationErrors('file');
        $this->postJson($this->url($lab, '/submissions'), $this->later('run.exe'))->assertJsonValidationErrors('file');
        $this->actingAs($this->teacher)->postJson($this->url($lab, '/submissions'), $this->later())->assertForbidden();
        $this->assertSame(0, File::count());
        // "later" can also say no.
        $this->actingAs($this->ana)->postJson($this->url($lab, '/submissions'), $this->work('Work.pdf', ['later' => '0']))->assertCreated()->assertJsonPath('data.number', 1);
    }

    public function test_a_quiz_has_one_submission_and_stays_once_someone_started(): void
    {
        $quiz = $this->lab(['type' => 'multiple_choice', 'title' => 'Quiz', 'max_score' => 1, 'time_limit' => 10]);
        $question = $quiz->quizQuestions()->create(['text' => 'Which?', 'position' => 1]);
        QuizChoice::insert(['activity_id' => $quiz->id, 'question_id' => $question->id, 'text' => 'This', 'is_correct' => true, 'position' => 1]);
        $give = "/api/classes/{$this->firstClass($this->course)->uuid}/activities/{$quiz->uuid}";

        $attempt = $quiz->quizAttempts()->create(['student_id' => $this->ana->id, 'term_id' => $this->term()->id, 'started_at' => now(), 'ends_at' => now()->addMinutes(10)]);
        $this->actingAs($this->teacher)->putJson($give, ['is_given' => false])->assertJsonPath('errors.is_given.0', 'Students already started this quiz, so they keep seeing it.');
        $attempt->delete();

        $quiz->update(['time_limit' => null]);
        $this->actingAs($this->ana)->postJson($this->url($quiz, '/quiz'), ['answers' => [$question->uuid => 0]])->assertCreated()
            ->assertJsonPath('data.number', 1)->assertJsonPath('data.earlier', [])->assertJsonPath('data.file', null);
        $calendar = '/api/calendar?from='.now()->toDateString().'&to='.now()->addDays(3)->toDateString();
        $this->getJson($calendar)->assertOk()->assertJsonPath('data.0.submission.number', 1);
        $this->actingAs($this->teacher)->getJson($this->url($quiz, '/submissions'))->assertOk()->assertJsonPath('data.0.number', 1)->assertJsonPath('data.0.earlier', []);
    }

    /** The second of two quick clicks comes with what was loaded before the first one was saved. */
    public function test_the_limit_counts_what_is_saved_by_now(): void
    {
        $lab = $this->lab(['max_submissions' => 1]);
        $class = $this->firstClass($this->course);
        $service = app(SubmissionService::class);
        $service->submit($lab, $class, $this->ana, $this->work()['file']);

        try {
            $service->submit($lab, $class, $this->ana, $this->work()['file']);
            $this->fail('The limit was ignored.');
        } catch (HttpException $refused) {
            $this->assertSame(409, $refused->getStatusCode());
        }
        // The same for a grade: the teacher has the first work open.
        $lab->update(['max_submissions' => 2]);
        $stale = Submission::sole();
        $service->submit($lab, $class, $this->ana, $this->work()['file']);
        $this->expectExceptionMessage('The student submitted another work in the meantime.');
        $service->grade($stale, $this->teacher, 10, null, 1);
    }
}

<?php

namespace Tests\Feature;

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\CourseClass;
use App\Models\Submission;
use App\Models\User;
use App\Repository\ActivityRepository;
use App\Service\NotificationService;
use Database\Seeders\BsitGradeSeeder;
use Database\Seeders\BsitQuizSeeder;
use Database\Seeders\BsitSeeder;
use Database\Seeders\SampleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class HomeTest extends TestCase
{
    public function test_todos_belong_to_one_user(): void
    {
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        $uuid = $this->actingAs($ana)->postJson('/api/todos', ['text' => 'Finish plate 6'])->assertCreated()->assertJsonPath('data.done', false)->json('data.uuid');

        $this->putJson("/api/todos/{$uuid}", ['done' => true])->assertJsonPath('data.done', true)->assertJsonPath('data.text', 'Finish plate 6');
        $this->putJson("/api/todos/{$uuid}", ['done' => false])->assertJsonPath('data.done', false);
        $this->postJson('/api/todos', ['text' => ''])->assertStatus(422);
        $this->getJson('/api/todos')->assertJsonCount(1, 'data');

        $this->actingAs($ben)->putJson("/api/todos/{$uuid}", ['done' => true])->assertNotFound();
        $this->deleteJson("/api/todos/{$uuid}")->assertNotFound();
        $this->deleteJson('/api/todos/not-a-uuid')->assertNotFound();
        $this->actingAs($ana)->deleteJson("/api/todos/{$uuid}")->assertNoContent();
    }

    public function test_announcements(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create();
        $uuid = $this->actingAs($admin)->postJson('/api/announcements', ['title' => 'Now', 'body' => 'Text'])->assertCreated()->json('data.uuid');
        $this->postJson('/api/announcements', ['title' => 'Later', 'body' => 'Text', 'published_at' => now()->addDay()->toISOString()])->assertCreated();
        $this->getJson('/api/announcements')->assertJsonCount(2, 'data');

        $this->actingAs($student)->getJson('/api/announcements')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Now');
        $this->deleteJson("/api/announcements/{$uuid}")->assertForbidden();
        $this->actingAs($admin)->deleteJson("/api/announcements/{$uuid}")->assertNoContent();
    }

    public function test_the_calendar_shows_everything_due_in_school_time(): void
    {
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        $course = $this->course(User::factory()->teacher()->create(), [$ana]);
        $this->activity($course, ['title' => 'Last of the year', 'due_at' => '2026-12-31T23:59']);
        $this->activity($course, ['title' => 'New year', 'due_at' => '2027-01-01T00:00']);

        $this->actingAs($ana)->getJson('/api/calendar?from=2026-12-01&to=2026-12-31')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Last of the Year')->assertJsonPath('data.0.submission', null);
        $this->getJson('/api/calendar?from=2027-01-01&to=2027-01-31')->assertJsonCount(1, 'data')->assertJsonPath('data.0.course.uuid', $course->uuid);
        $this->getJson('/api/calendar?from=soon')->assertJsonValidationErrors(['from', 'to']);
        $this->actingAs($ben)->getJson('/api/calendar?from=2026-12-01&to=2027-01-31')->assertJsonCount(0, 'data');
    }

    public function test_notifications(): void
    {
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        app(NotificationService::class)->send([$ana->id, $ben->id, $ana->id], 'Hello');

        $this->actingAs($ana)->getJson('/api/notifications')->assertJsonPath('unread', 1)->assertJsonCount(1, 'data');
        $this->postJson('/api/notifications/read')->assertNoContent();
        $this->getJson('/api/notifications')->assertJsonPath('unread', 0);
        $this->actingAs($ben)->getJson('/api/notifications')->assertJsonPath('unread', 1);
    }

    public function test_sample_data_matches_the_website(): void
    {
        $this->seed(SampleSeeder::class);
        $this->actingAs(User::firstWhere('first_name', 'Juan'));

        $this->getJson('/api/courses?status=enrolled')->assertJsonCount(8, 'data');
        $this->getJson('/api/courses?status=completed')->assertJsonCount(2, 'data');
        $this->getJson('/api/friends')->assertJsonCount(4, 'data');
        $this->getJson('/api/friend-requests')->assertJsonCount(1, 'data');
        $this->getJson('/api/teachers')->assertJsonCount(8, 'data');
        $this->getJson('/api/activities')->assertJsonCount(10, 'data')->assertJsonPath('data.0.title', 'Quiz 4: IP Addressing');
        foreach (['locker' => 2, 'uploads' => 10, 'school' => 2, 'catalog' => 2] as $shelf => $count) {
            $this->getJson("/api/files?shelf={$shelf}")->assertJsonCount($count, 'data');
        }
    }

    public function test_the_scaffolding_command_makes_working_files(): void
    {
        $files = array_map(app_path(...), ['Repository/TempThingRepository.php', 'Service/TempThingService.php', 'Http/Resources/TempThingResource.php', 'Http/Controllers/TempThingController.php']);

        try {
            $this->artisan('make:api-scoped', ['name' => 'TempThing'])->expectsConfirmation('Model [TempThing] does not exist. Do you want to create it with migration?', 'no')->assertSuccessful();
            foreach ($files as $file) {
                $this->assertFileExists($file);
                $this->assertStringNotContainsStringIgnoringCase('dummy', file_get_contents($file));
                token_get_all(file_get_contents($file), TOKEN_PARSE);
            }
            $this->assertStringContainsString('function createTempThing', file_get_contents($files[1]));
        } finally {
            File::delete($files);
        }
    }

    public function test_students_see_what_they_forgot(): void
    {
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        $course = $this->course(User::factory()->teacher()->create(), [$ana, $ben]);
        $forgot = $this->activity($course, ['title' => 'Forgot', 'due_at' => now()->subDays(3)]);
        $this->activity($course, ['title' => 'Closed', 'due_at' => now()->subDays(3), 'allow_late' => false]);
        $this->activity($course, ['title' => 'Planned', 'due_at' => now()->subDays(3), 'given_at' => null]);
        $this->activity($course, ['title' => 'Next', 'due_at' => now()->addDays(3)]);
        $this->handIn($forgot, $this->firstClass($course), $ben);
        $this->travelTo(now(config('elms.timezone'))->setTime(15, 0));
        $this->activity($course, ['title' => 'Closed this morning', 'due_at' => now()->subHours(5), 'allow_late' => false]);
        $this->activity($course, ['title' => 'Late today', 'due_at' => now()->subHours(5)]);
        $this->actingAs($ana)->getJson('/api/activities')->assertJsonPath('data.*.title', ['Late Today', 'Next']);

        $this->actingAs($ana)->getJson('/api/activities/overdue')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Forgot')->assertJsonPath('data.0.course.uuid', $course->uuid);
        $this->actingAs($ben)->getJson('/api/activities/overdue')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs(User::factory()->teacher()->create())->getJson('/api/activities/overdue')->assertForbidden();

        // Taking it again: only the newest class counts, also when the old term is still open.
        $this->classOf($course, User::factory()->teacher()->create(), [$ana], $this->term('Second term', '2026-11-01'));
        $this->actingAs($ana)->getJson('/api/activities/overdue')->assertJsonCount(0, 'data');
        $this->getJson('/api/activities')->assertJsonCount(0, 'data');
    }

    public function test_teachers_see_what_waits_for_a_grade_in_their_classes(): void
    {
        [$ana, $ben, $cara, $gone] = User::factory()->student()->count(4)->create();
        [$teacher, $other] = User::factory()->teacher()->count(2)->create();
        $course = $this->course($teacher, [$ana, $ben]);
        $class = $this->firstClass($course);
        $theirs = $this->classOf($course, $other, [$cara]);
        $first = $this->activity($course, ['title' => 'First', 'due_at' => now()->subDay()]);
        $second = $this->activity($course, ['title' => 'Second', 'due_at' => now()->addDay()]);
        app(ActivityRepository::class)->schedule($theirs, $first, ['given_at' => now(), 'due_at' => null]);

        $this->handIn($first, $class, $ana, 2);
        $this->handIn($first, $class, $ben, 1);
        $this->handIn($second, $class, $ana, 4, 90);
        $this->handIn($second, $class, $ben, 3);
        $this->handIn($first, $theirs, $cara, 5);
        // Not in the class anymore.
        $this->handIn($first, $class, $gone, 9);

        $this->actingAs($teacher)->getJson('/api/activities/to-grade')->assertOk()->assertJsonPath('data.*.title', ['Second', 'First'])
            ->assertJsonPath('data.*.waiting_count', [1, 2])->assertJsonPath('data.1.class.uuid', $class->uuid)->assertJsonPath('data.1.waiting_since', now()->subDays(2)->startOfSecond()->toJSON());
        $ana->update(['is_active' => false]);
        $this->getJson('/api/activities/to-grade')->assertJsonPath('data.*.waiting_count', [1, 1]);
        $this->actingAs($other)->getJson('/api/activities/to-grade')->assertJsonCount(1, 'data')->assertJsonPath('data.0.waiting_count', 1)->assertJsonPath('data.0.class.uuid', $theirs->uuid);
        $this->actingAs($ben)->getJson('/api/activities/to-grade')->assertForbidden();
    }

    public function test_the_sample_sections(): void
    {
        $admin = User::factory()->admin()->create();
        $this->seed([BsitSeeder::class, BsitSeeder::class, BsitQuizSeeder::class, BsitGradeSeeder::class]);

        $this->assertDatabaseCount('students', 15)->assertDatabaseCount('courses', 5)->assertDatabaseCount('activities', 50)->assertDatabaseCount('lessons', 25)->assertDatabaseCount('classes', 15)->assertDatabaseCount('enrollments', 14 * 5 + 2)->assertDatabaseCount('group_members', 15);
        foreach (['Adrian' => 5, 'Ethan' => 2, 'Jasmine' => 5, 'Oscar' => 5] as $name => $count) {
            $this->actingAs(User::firstWhere('first_name', $name))->getJson('/api/courses?status=enrolled')->assertJsonCount($count, 'data');
        }
        $this->actingAs(User::firstWhere('first_name', 'Adrian'))->getJson('/api/activities/overdue')->assertJsonCount(1, 'data');
        $this->assertSame(0, Submission::whereNotNull('file_id')->whereNotNull('graded_at')->whereNull('feedback')->count());
        // Nothing is due or handed in before it was given.
        $this->assertSame(0, DB::table('class_activities')->whereColumn('due_at', '<=', 'given_at')->count());
        $this->assertSame(0, DB::table('submissions')->join('enrollments', fn ($join) => $join->on('enrollments.student_id', 'submissions.student_id')->on('enrollments.term_id', 'submissions.term_id'))
            ->join('class_activities', fn ($join) => $join->on('class_activities.class_id', 'enrollments.class_id')->on('class_activities.activity_id', 'submissions.activity_id'))
            ->where(fn ($wrong) => $wrong->whereColumn('submitted_at', '<', 'given_at')->orWhereColumn('given_at', '<', 'enrolled_at'))->count());
        $this->assertSame([$admin->id], Activity::distinct()->pluck('created_by')->all());
        // The quizzes: ten, and in each class two students took the first one.
        $quizzes = Activity::whereIn('type', ['matching', 'multiple_choice'])->withCount('submissions')->get();
        $this->assertSame([6, 0, 6, 0, 6, 0, 6, 0, 6, 0], $quizzes->sortBy('id')->pluck('submissions_count')->all());
        $this->assertEqualsCanonicalizing([5.0, 3.0, 5.0, 3.0, 5.0, 3.0], $quizzes->firstWhere('type', ActivityType::MultipleChoice)->submissions()->pluck('score')->all());
        $this->assertSame(5, CourseClass::distinct()->count('teacher_id'));
        $this->actingAs(User::firstWhere('first_name', 'Elena'))->getJson('/api/activities/to-grade')->assertJsonPath('data.*.waiting_count', [1, 1, 1, 1, 1])->assertJsonPath('data.*.class.code', ['1A', '1A', '1B', '1B', '2A']);
    }

    public function test_sample_work_never_goes_into_a_real_course(): void
    {
        [$teacher, $student] = [User::factory()->teacher()->create(), User::factory()->student()->create()];
        $course = $this->course($teacher, [$student]);
        $course->update(['code' => 'IT101']);
        $activity = $this->activity($course, ['title' => 'Mine']);
        $this->handIn($activity, $this->firstClass($course), $student);

        $this->seed([BsitQuizSeeder::class, BsitGradeSeeder::class]);
        $this->assertSame([$activity->id], $course->activities()->pluck('id')->all());
        $this->assertNull(Submission::sole()->graded_at);
    }

    private function handIn(Activity $activity, CourseClass $class, User $student, int $daysAgo = 1, ?float $score = null): void
    {
        Submission::create([
            'activity_id' => $activity->id, 'student_id' => $student->id, 'term_id' => $class->term_id,
            'submitted_at' => now()->subDays($daysAgo)->startOfSecond(), 'score' => $score, 'graded_at' => $score === null ? null : now(),
        ]);
    }
}

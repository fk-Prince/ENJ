<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\ClassActivity;
use App\Models\File;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** What is inside a module: handouts, texts, activities, laboratory exercises and task performances. */
class ModuleTest extends TestCase
{
    private function pdf(string $name = 'Handout.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n");
    }

    public function test_every_kind_has_the_right_fields(): void
    {
        $teacher = User::factory()->teacher()->create();
        $course = $this->course($teacher);
        $module = $course->lessons()->create(['title' => 'One', 'position' => 1]);
        $elsewhere = $this->course($teacher)->lessons()->create(['title' => 'Other', 'position' => 1]);
        $url = "/api/courses/{$course->uuid}/activities";
        $json = ['Accept' => 'application/json'];
        $due = now()->addDay()->toISOString();
        $class = ['class_uuid' => $this->firstClass($course)->uuid];
        $in = ['lesson_uuid' => $module->uuid, ...$class];

        $this->actingAs($teacher);
        $this->post($url, ['type' => 'handout', 'title' => 'Handout 1', 'file' => $this->pdf(), ...$in, 'max_score' => 50, 'due_at' => $due], $json)
            ->assertCreated()->assertJsonPath('data.file.name', 'Handout.pdf')->assertJsonPath('data.max_score', null)->assertJsonPath('data.due_at', null)
            ->assertJsonPath('data.lesson_uuid', $module->uuid)->assertJsonPath('data.position', 1);
        $this->postJson($url, ['type' => 'handout', 'title' => 'Empty', ...$in])->assertJsonValidationErrors('file');
        $this->postJson($url, ['type' => 'text', 'title' => 'Empty', ...$in])->assertJsonValidationErrors('instructions');
        $this->postJson($url, ['type' => 'text', 'title' => 'Essay', 'instructions' => 'Write', 'max_score' => 20, ...$in])->assertJsonValidationErrors('due_at');
        $this->postJson($url, ['type' => 'text', 'title' => 'Essay', 'instructions' => 'Write', 'max_score' => 20, 'due_at' => $due, ...$in])->assertCreated()->assertJsonPath('data.max_score', 20);
        $this->postJson($url, ['type' => 'text', 'title' => 'Read', 'instructions' => 'Read', 'max_score' => null, 'due_at' => $due, ...$in])->assertCreated()->assertJsonPath('data.due_at', null);
        foreach (['activity', 'laboratory', 'task'] as $position => $type) {
            $this->postJson($url, ['type' => $type, 'title' => 'No score', 'max_score' => null, 'due_at' => $due, ...$class])->assertJsonValidationErrors('max_score');
            $this->postJson($url, ['type' => $type, 'title' => 'No date', 'max_score' => 50, ...$in])->assertJsonValidationErrors('due_at');
            $this->post($url, ['type' => $type, 'title' => 'Complete', 'max_score' => 50, 'due_at' => $due, 'file' => $this->pdf(), ...$in], $json)
                ->assertCreated()->assertJsonPath('data.type', $type)->assertJsonPath('data.position', $position + 4);
        }
        $this->postJson($url, ['type' => 'text', 'title' => 'Nowhere', 'instructions' => 'Text'])->assertJsonPath('errors.lesson_uuid.0', 'Choose a module.');
        $this->putJson('/api/activities/'.$course->activities()->value('uuid'), ['lesson_uuid' => null])->assertJsonValidationErrors('lesson_uuid');
        $this->postJson($url, ['type' => 'exam', 'title' => 'X', 'due_at' => $due])->assertJsonValidationErrors('type');
        $this->postJson($url, ['title' => 'X', 'due_at' => $due, 'lesson_uuid' => $elsewhere->uuid])->assertJsonValidationErrors('lesson_uuid');
        $this->post($url, ['type' => 'handout', 'title' => 'X', 'file' => UploadedFile::fake()->createWithContent('a.php', '<?php')], $json)->assertJsonValidationErrors('file');
    }

    public function test_only_people_of_the_course_open_its_files(): void
    {
        $teacher = User::factory()->teacher()->create();
        [$ana, $outsider] = User::factory()->student()->count(2)->create();
        $course = $this->course($teacher, [$ana]);
        $module = $course->lessons()->create(['title' => 'One', 'position' => 1]);
        $json = ['Accept' => 'application/json'];
        $data = $this->actingAs($teacher)->post("/api/courses/{$course->uuid}/activities", ['type' => 'handout', 'title' => 'Handout', 'file' => $this->pdf(), 'lesson_uuid' => $module->uuid, 'class_uuid' => $this->firstClass($course)->uuid], $json)->json('data');
        $old = $data['file']['uuid'];

        $this->actingAs($ana)->get("/api/files/{$old}/download")->assertOk();
        $this->actingAs($outsider)->getJson("/api/files/{$old}/download")->assertForbidden();
        $this->actingAs(User::factory()->teacher()->create())->getJson("/api/files/{$old}/download")->assertForbidden();

        // Still used, so the cleaning up at night leaves it alone.
        $this->travel(2)->days();
        $this->artisan('files:prune');
        $this->assertDatabaseHas('files', ['uuid' => $old]);

        $new = $this->actingAs($teacher)->post("/api/activities/{$data['uuid']}", ['_method' => 'PUT', 'file' => $this->pdf('New.pdf')], $json)->assertOk()->assertJsonPath('data.file.name', 'New.pdf')->json('data.file.uuid');
        $this->actingAs($ana)->getJson("/api/files/{$old}/download")->assertForbidden();
        $this->actingAs($teacher)->putJson("/api/activities/{$data['uuid']}", ['remove_file' => true])->assertJsonValidationErrors('file');
        $this->putJson("/api/activities/{$data['uuid']}", ['remove_file' => true, 'instructions' => 'Text instead'])->assertOk()->assertJsonPath('data.file', null);
        $this->travel(2)->days();
        $this->artisan('files:prune');
        $this->assertFalse(File::whereIn('uuid', [$old, $new])->exists());
    }

    public function test_late_work_and_scores_that_were_given(): void
    {
        $teacher = User::factory()->teacher()->create();
        $ana = User::factory()->student()->create();
        $course = $this->course($teacher, [$ana]);
        $file = fn () => ['file' => UploadedFile::fake()->createWithContent('a.txt', 'a')];
        $closed = $this->activity($course, ['title' => 'Closed', 'due_at' => now()->subHour(), 'allow_late' => false]);
        $late = $this->activity($course, ['type' => 'laboratory', 'title' => 'Late', 'due_at' => now()->subHour(), 'max_score' => 50]);
        $text = $this->activity($course, ['type' => 'text', 'title' => 'Read', 'instructions' => 'Read', 'max_score' => null]);

        $this->actingAs($ana)->postJson("/api/activities/{$closed->uuid}/submissions", $file())->assertStatus(422)->assertJsonPath('message', 'The due date is over, and late work is not accepted.');
        $this->postJson("/api/activities/{$text->uuid}/submissions", $file())->assertStatus(422);
        $work = $this->postJson("/api/activities/{$late->uuid}/submissions", $file())->assertCreated()->json('data.uuid');

        $this->actingAs($teacher)->patchJson("/api/submissions/{$work}", ['score' => 45])->assertOk();
        $this->putJson("/api/activities/{$late->uuid}", ['max_score' => 40])->assertJsonValidationErrors('max_score');
        $this->putJson("/api/activities/{$late->uuid}", ['type' => 'handout', 'instructions' => 'Text'])->assertJsonValidationErrors('type');
        $this->putJson("/api/activities/{$late->uuid}", ['title' => 'Later'])->assertOk()->assertJsonPath('data.max_score', 50);
    }

    public function test_removing_a_module_removes_what_is_in_it(): void
    {
        $course = $this->course(User::factory()->teacher()->create());
        $this->actingAs(User::factory()->admin()->create());
        $picture = UploadedFile::fake()->createWithContent('a.webp', file_get_contents(database_path('seeders/covers/course-math-800.webp')));
        $module = $this->post("/api/courses/{$course->uuid}/lessons", ['title' => 'One', 'cover' => $picture], ['Accept' => 'application/json'])->assertCreated()->json('data');
        $this->assertNotNull($module['cover_url']);
        $cover = $course->lessons()->value('cover_path');
        $quiz = $this->activity($course, ['title' => 'Quiz', 'due_at' => now()]);

        $other = $course->lessons()->create(['title' => 'Two', 'position' => 2]);
        $stays = $this->activity($course, ['title' => 'Stays', 'due_at' => now(), 'lesson_id' => $other->id]);

        $this->deleteJson("/api/lessons/{$module['uuid']}")->assertNoContent();
        $this->assertModelMissing($quiz);
        $this->assertModelExists($stays);
        $this->disk('public')->assertMissing($cover);
    }

    public function test_students_only_see_what_is_given(): void
    {
        $teacher = User::factory()->teacher()->create();
        $ana = User::factory()->student()->create();
        $course = $this->course($teacher, [$ana]);
        $reading = $this->activity($course, ['type' => 'text', 'title' => 'Read', 'instructions' => 'Read', 'max_score' => null]);
        $reading->finishers()->attach($ana->id, ['completed_at' => now(), 'term_id' => $this->term()->id]);
        $class = ['class_uuid' => $this->firstClass($course)->uuid];
        $data = [...$class, 'type' => 'laboratory', 'title' => 'Lab', 'max_score' => 50, 'due_at' => now()->addDay()->toISOString(), 'lesson_uuid' => $reading->lesson->uuid, 'file' => $this->pdf(), 'is_given' => '0'];
        $lab = $this->actingAs($teacher)->post("/api/courses/{$course->uuid}/activities", $data, ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.given_at', null)->json('data');
        $this->getJson("/api/courses/{$course->uuid}")->assertJsonCount(2, 'data.activities');
        $this->getJson('/api/activities')->assertJsonCount(1, 'data');

        $work = fn () => ['file' => UploadedFile::fake()->createWithContent('a.txt', 'a')];
        $calendar = '/api/calendar?from='.now()->subDay()->toDateString().'&to='.now()->addDays(3)->toDateString();
        $this->actingAs($ana)->getJson("/api/courses/{$course->uuid}")->assertJsonCount(1, 'data.activities')->assertJsonPath('data.lessons.0.parts_total', 1);
        $this->getJson('/api/courses?status=completed')->assertJsonCount(1, 'data')->assertJsonPath('data.0.next_activity', null);
        $this->getJson('/api/activities')->assertJsonCount(0, 'data');
        $this->getJson($calendar)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/notifications')->assertJsonCount(0, 'data');
        $this->getJson("/api/activities/{$lab['uuid']}")->assertForbidden();
        $this->getJson("/api/files/{$lab['file']['uuid']}/download")->assertForbidden();
        $this->postJson("/api/activities/{$lab['uuid']}/submissions", $work())->assertForbidden();
        $this->postJson("/api/courses/{$course->uuid}/views", ['activity_uuid' => $lab['uuid']])->assertForbidden();

        $this->actingAs($teacher)->putJson("/api/activities/{$lab['uuid']}", ['is_given' => true, ...$class])->assertOk();
        $givenAt = fn () => ClassActivity::where('activity_id', Activity::firstWhere('uuid', $lab['uuid'])->id)->sole()->given_at;
        $given = $givenAt();
        $this->assertNotNull($given);
        $this->travel(1)->hours();
        $this->putJson("/api/activities/{$lab['uuid']}", ['is_given' => true, ...$class])->assertOk();
        $this->assertEquals($given, $givenAt());
        $this->actingAs($ana)->getJson('/api/notifications')->assertJsonCount(1, 'data')->assertJsonPath('data.0.text', 'New laboratory exercise in Welding: Lab');
        $this->getJson('/api/courses?status=completed')->assertJsonCount(0, 'data');
        $this->getJson($calendar)->assertJsonCount(1, 'data');
        $this->postJson("/api/activities/{$lab['uuid']}/submissions", $work())->assertCreated();
        $this->actingAs($teacher)->putJson("/api/activities/{$lab['uuid']}", ['is_given' => false, ...$class])->assertJsonValidationErrors('is_given');
    }

    public function test_titles_start_with_capitals(): void
    {
        $course = $this->course(User::factory()->teacher()->create(), [], 'welding for beginners');
        $this->actingAs(User::factory()->admin()->create());

        foreach (['asd' => 'Asd', 'set up a local network' => 'Set Up a Local Network', 'the iPhone and NC II' => 'The iPhone and NC II', '2nd tech-voc plate' => '2nd Tech-voc Plate', "señor's ñora" => "Señor's Ñora"] as $typed => $shown) {
            $this->postJson("/api/courses/{$course->uuid}/lessons", ['title' => $typed])->assertCreated()->assertJsonPath('data.title', $shown);
        }
        $this->getJson("/api/courses/{$course->uuid}")->assertJsonPath('data.title', 'Welding for Beginners');
    }

    public function test_links_work_with_the_last_part_of_an_id(): void
    {
        $student = User::factory()->student()->create();
        $course = $this->course(User::factory()->teacher()->create(), [$student]);
        $this->actingAs($student);

        $this->getJson('/api/courses/'.substr($course->uuid, -12))->assertOk()->assertJsonPath('data.uuid', $course->uuid);
        $this->getJson('/api/profiles/'.substr($student->uuid, -12))->assertOk();
        $this->getJson("/api/courses/{$course->uuid}")->assertOk();
        $this->getJson('/api/courses/'.str_repeat('0', 12))->assertNotFound();
        $this->getJson('/api/courses/nonsense')->assertNotFound();
        $this->actingAs(User::factory()->student()->create())->getJson('/api/courses/'.substr($course->uuid, -12))->assertForbidden();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Room;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** A class has its own code, teacher and students. The modules are shared by the course, and each class gets sections when its teacher gives them. */
class ClassTest extends TestCase
{
    public function test_admins_manage_classes(): void
    {
        [$teacher, $other] = User::factory()->teacher()->count(2)->create();
        $student = User::factory()->student()->create();
        $course = $this->course($teacher, [], 'Cooking');
        $url = "/api/courses/{$course->uuid}/classes";
        foreach ([$teacher, $student] as $person) {
            $this->actingAs($person)->postJson($url, ['year' => 1])->assertForbidden();
            $this->putJson("/api/classes/{$this->firstClass($course)->uuid}", ['teacher_uuid' => ''])->assertForbidden();
            $this->deleteJson("/api/classes/{$this->firstClass($course)->uuid}")->assertForbidden();
            $this->postJson("/api/classes/{$this->firstClass($course)->uuid}/students", ['student_uuids' => [$student->uuid]])->assertForbidden();
        }

        $this->actingAs(User::factory()->admin('school_admin')->create());
        $this->postJson($url)->assertJsonPath('errors.year.0', 'Choose a year or grade.');
        $this->postJson($url, ['year' => 6])->assertJsonPath('errors.year.0', 'Choose a year or grade.');
        $a = $this->postJson($url, ['year' => 4, 'teacher_uuid' => $other->uuid])->assertCreated()->assertJsonPath('data.code', '4A')->assertJsonPath('data.teacher.uuid', $other->uuid)->json('data.uuid');
        // The next class of that year gets the next letter. Another year and another course start with A.
        $b = $this->postJson($url, ['year' => 4, 'code' => '9Z'])->assertCreated()->assertJsonPath('data.code', '4B')->json('data.uuid');
        $eleven = $this->postJson($url, ['year' => 11])->assertJsonPath('data.code', '11A')->json('data.uuid');
        $this->postJson("/api/courses/{$this->course($teacher)->uuid}/classes", ['year' => 4])->assertJsonPath('data.code', '4A');
        // Nobody can change it.
        $this->putJson("/api/classes/{$a}", ['year' => 2, 'code' => 'X', 'teacher_uuid' => $other->uuid])->assertOk()->assertJsonPath('data.code', '4A');
        // A letter that is free again is used first.
        $this->deleteJson("/api/classes/{$b}")->assertNoContent();
        $this->deleteJson("/api/classes/{$eleven}")->assertNoContent();
        $this->getJson("/api/courses/{$course->uuid}")->assertJsonCount(2, 'data.classes');
        $this->getJson("/api/courses/{$course->uuid}?class={$a}")->assertJsonPath('data.class.uuid', $a)->assertJsonPath('data.class.code', '4A');
        $this->getJson('/api/courses?search='.urlencode($other->last_name))->assertJsonFragment(['uuid' => $course->uuid]);

        // A class with students can't be removed by accident.
        $this->postJson("/api/classes/{$a}/students", ['student_uuids' => [$student->uuid]])->assertOk();
        $this->assertNotEmpty($this->deleteJson("/api/classes/{$a}")->assertStatus(422)->json('message'));
        // Enrolling in another class of the course moves the student.
        $b = $this->postJson($url, ['year' => 4])->assertJsonPath('data.code', '4B')->json('data.uuid');
        $this->postJson("/api/classes/{$b}/students", ['student_uuids' => [$student->uuid]])->assertExactJson(['enrolled' => 1]);
        $this->getJson("/api/classes/{$a}/students")->assertJsonCount(0, 'data');
        $this->getJson("/api/classes/{$b}/students")->assertJsonCount(1, 'data');
        // The sections stay in the course when their class goes.
        $lesson = $course->lessons()->create(['title' => 'One', 'position' => 1]);
        $text = $this->postJson("/api/courses/{$course->uuid}/activities", ['type' => 'text', 'title' => 'Read', 'instructions' => 'Text', 'lesson_uuid' => $lesson->uuid, 'class_uuid' => $a])->assertCreated()->json('data.uuid');
        $this->deleteJson("/api/classes/{$a}")->assertNoContent();
        $this->getJson("/api/courses/{$course->uuid}?class={$b}")->assertJsonPath('data.activities.0.uuid', $text)->assertJsonPath('data.activities.0.given_at', null);

        $this->actingAs($student)->getJson("/api/courses/{$course->uuid}")->assertOk()->assertJsonCount(1, 'data.classes')->assertJsonPath('data.class.code', '4B')->assertJsonCount(0, 'data.activities');
        $this->actingAs($other)->getJson("/api/courses/{$course->uuid}")->assertForbidden();
        // Asking for a class of someone else shows their own.
        $this->actingAs($teacher)->getJson("/api/courses/{$course->uuid}?class={$b}")->assertJsonCount(1, 'data.classes')->assertJsonPath('data.class.uuid', $this->firstClass($course)->uuid);
        $this->getJson("/api/classes/{$b}/students")->assertForbidden();
    }

    public function test_one_section_is_given_to_two_classes(): void
    {
        [$one, $two] = User::factory()->teacher()->count(2)->create();
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        $course = $this->course($one, [$ana]);
        $first = $this->firstClass($course);
        $second = $this->classOf($course, $two, [$ben]);
        $module = $course->lessons()->create(['title' => 'One', 'position' => 1]);
        $day = fn (int $days) => now()->addDays($days)->startOfMinute()->toISOString();
        $work = fn () => ['file' => UploadedFile::fake()->createWithContent('a.txt', 'a')];
        $calendar = '/api/calendar?from='.now()->toDateString().'&to='.now()->addDays(9)->toDateString();

        // Someone else's class can't get anything from this teacher.
        $data = ['type' => 'laboratory', 'title' => 'Lab', 'max_score' => 50, 'lesson_uuid' => $module->uuid, 'due_at' => $day(1), 'file' => UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n%%EOF\n")];
        $this->actingAs($one)->post("/api/courses/{$course->uuid}/activities", [...$data, 'class_uuid' => $second->uuid], ['Accept' => 'application/json'])->assertJsonValidationErrors('class_uuid');
        $this->assertSame(0, Activity::count());
        $lab = $this->post("/api/courses/{$course->uuid}/activities", [...$data, 'class_uuid' => $first->uuid], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.due_at', $day(1))->json('data');
        $this->assertSame([1, 0], [$ana->notifications()->count(), $ben->notifications()->count()]);
        $sent = $this->actingAs($ana)->postJson("/api/activities/{$lab['uuid']}/submissions", $work())->assertCreated()->json('data');

        // The other class doesn't have it yet. Its teacher sees that it is there, its student sees nothing.
        $this->actingAs($ben)->getJson("/api/courses/{$course->uuid}")->assertOk()->assertJsonCount(1, 'data.lessons')->assertJsonCount(0, 'data.activities');
        $this->getJson('/api/activities')->assertJsonCount(0, 'data');
        $this->getJson($calendar)->assertJsonCount(0, 'data');
        $this->getJson("/api/activities/{$lab['uuid']}")->assertForbidden();
        $this->getJson("/api/files/{$lab['file']['uuid']}/download")->assertForbidden();
        $this->postJson("/api/activities/{$lab['uuid']}/submissions", $work())->assertForbidden();
        $this->postJson("/api/activities/{$lab['uuid']}/finish")->assertForbidden();
        $this->postJson("/api/courses/{$course->uuid}/views", ['activity_uuid' => $lab['uuid']])->assertForbidden();
        $this->postJson("/api/courses/{$course->uuid}/views")->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/classmates')->assertJsonCount(0, 'data');

        $this->actingAs($two)->getJson("/api/courses/{$course->uuid}")->assertJsonCount(1, 'data.classes')->assertJsonPath('data.class.uuid', $second->uuid)
            ->assertJsonPath('data.activities.0.given_at', null)->assertJsonPath('data.activities.0.due_at', null)->assertJsonPath('data.activities.0.can_edit', false)->assertJsonPath('data.activities.0.submissions_count', 0);
        $this->getJson($calendar)->assertJsonCount(0, 'data');
        // Nothing of the students of the first class.
        $this->getJson("/api/classes/{$first->uuid}/students")->assertForbidden();
        $this->getJson("/api/activities/{$lab['uuid']}/submissions")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/files/{$sent['file']['uuid']}/download")->assertForbidden();
        $this->patchJson("/api/submissions/{$sent['uuid']}", ['score' => 1])->assertForbidden();
        $this->postJson("/api/courses/{$course->uuid}/views")->assertJsonCount(2, 'data');

        // They give it to their own class with their own due date. What it says stays with who added it.
        $give = "/api/classes/{$second->uuid}/activities/{$lab['uuid']}";
        $this->putJson("/api/classes/{$first->uuid}/activities/{$lab['uuid']}", ['is_given' => true, 'due_at' => $day(5)])->assertForbidden();
        $this->putJson($give, ['is_given' => true])->assertJsonValidationErrors('due_at');
        $this->putJson($give, ['is_given' => false, 'due_at' => $day(3)])->assertOk()->assertJsonPath('data.given_at', null)->assertJsonPath('data.due_at', $day(3));
        $this->assertSame(0, $ben->notifications()->count());
        $this->actingAs($ben)->getJson("/api/activities/{$lab['uuid']}")->assertForbidden();
        $this->actingAs($two)->putJson($give, ['is_given' => true, 'due_at' => $day(3), 'allow_late' => false])->assertOk()->assertJsonPath('data.due_at', $day(3))->assertJsonPath('data.allow_late', false);
        $this->assertSame([1, 1], [$ana->notifications()->count(), $ben->notifications()->count()]);
        $this->putJson("/api/activities/{$lab['uuid']}", ['title' => 'Mine'])->assertForbidden();
        $this->deleteJson("/api/activities/{$lab['uuid']}")->assertForbidden();

        $this->actingAs($ana)->getJson($calendar)->assertJsonCount(1, 'data')->assertJsonPath('data.0.due_at', $day(1));
        $this->actingAs($ben)->getJson('/api/activities')->assertJsonCount(1, 'data')->assertJsonPath('data.0.due_at', $day(3));
        $this->getJson("/api/files/{$lab['file']['uuid']}/download")->assertOk();
        $this->getJson("/api/activities/{$lab['uuid']}")->assertOk()->assertJsonPath('data.due_at', $day(3))->assertJsonPath('data.submission', null);
        $bens = $this->postJson("/api/activities/{$lab['uuid']}/submissions", $work())->assertCreated()->json('data');

        // Each teacher grades their own class.
        $this->actingAs($two)->getJson("/api/activities/{$lab['uuid']}/submissions")->assertJsonCount(1, 'data')->assertJsonPath('data.0.student.uuid', $ben->uuid);
        $this->patchJson("/api/submissions/{$bens['uuid']}", ['score' => 20])->assertOk();
        $this->putJson($give, ['is_given' => false])->assertJsonValidationErrors('is_given');
        $this->actingAs($one)->patchJson("/api/submissions/{$bens['uuid']}", ['score' => 1])->assertForbidden();
        $this->getJson("/api/files/{$bens['file']['uuid']}/download")->assertForbidden();
        $this->patchJson("/api/submissions/{$sent['uuid']}", ['score' => 45])->assertOk();
        $this->getJson("/api/courses/{$course->uuid}")->assertJsonPath('data.activities.0.submissions_count', 1)->assertJsonPath('data.activities.0.score_avg', 45)->assertJsonPath('data.activities.0.can_edit', true)->assertJsonPath('data.class.progress', 100);
        // The highest score counts for everyone, so it can't go below a score in any class.
        $this->putJson("/api/activities/{$lab['uuid']}", ['max_score' => 44])->assertJsonValidationErrors('max_score');

        // Admins see each class.
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson("/api/courses/{$course->uuid}?class={$second->uuid}")->assertJsonCount(2, 'data.classes')->assertJsonPath('data.activities.0.score_avg', 20)->assertJsonPath('data.activities.0.due_at', $day(3));
        $this->getJson("/api/activities/{$lab['uuid']}/submissions?class={$first->uuid}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.student.uuid', $ana->uuid);
        $rows = $this->getJson($calendar)->assertJsonCount(2, 'data')->json('data');
        $this->assertSame([[$first->uuid, $day(1)], [$second->uuid, $day(3)]], array_map(fn (array $row) => [$row['class']['uuid'], $row['due_at']], $rows));
        $this->getJson('/api/activities')->assertJsonCount(2, 'data')->assertJsonPath('data.0.class.code', $first->code);
        $this->postJson("/api/classes/{$first->uuid}/students", ['student_uuids' => [$ben->uuid]])->assertOk();
        // Who moves takes their work along, and their new teacher sees it.
        $this->actingAs($one)->getJson("/api/activities/{$lab['uuid']}/submissions")->assertJsonCount(2, 'data');
        $this->actingAs($two)->getJson("/api/files/{$bens['file']['uuid']}/download")->assertForbidden();
    }

    public function test_sections_of_an_administrator_are_in_every_class_and_stay(): void
    {
        [$one, $two] = User::factory()->teacher()->count(2)->create();
        $ana = User::factory()->student()->create();
        $course = $this->course($one, [$ana]);
        $first = $this->firstClass($course);
        $this->classOf($course, $two);
        $module = $course->lessons()->create(['title' => 'One', 'position' => 1]);
        $data = ['type' => 'text', 'title' => 'Read', 'instructions' => 'Text', 'lesson_uuid' => $module->uuid];
        $super = User::factory()->admin()->create();
        $local = User::factory()->admin('school_admin')->inSchools(...$course->classes()->with('school')->get()->pluck('school')->unique('id'))->create();
        $default = $this->actingAs($super)->postJson("/api/courses/{$course->uuid}/activities", $data)->assertCreated()->assertJsonPath('data.can_edit', true)->json('data.uuid');

        // Every teacher has it, students only once it is given.
        foreach ([$one, $two] as $teacher) {
            $this->actingAs($teacher)->getJson("/api/courses/{$course->uuid}")->assertJsonPath('data.activities.0.uuid', $default)->assertJsonPath('data.activities.0.given_at', null)->assertJsonPath('data.activities.0.can_edit', false);
        }
        $this->actingAs($ana)->getJson("/api/courses/{$course->uuid}")->assertJsonCount(0, 'data.activities');
        $this->actingAs($one)->putJson("/api/classes/{$first->uuid}/activities/{$default}", ['is_given' => true])->assertOk();
        $this->actingAs($ana)->getJson("/api/courses/{$course->uuid}")->assertJsonCount(1, 'data.activities');

        $only = 'An administrator added this, so only an administrator can change or remove it.';
        foreach ([$one, $local] as $person) {
            $this->actingAs($person)->getJson("/api/courses/{$course->uuid}")->assertJsonPath('data.activities.0.can_edit', false);
            $this->putJson("/api/activities/{$default}", ['title' => 'X'])->assertForbidden();
            $this->deleteJson("/api/activities/{$default}")->assertForbidden()->assertJsonPath('message', $only);
            $this->deleteJson("/api/lessons/{$module->uuid}")->assertForbidden();
            $this->deleteJson("/api/courses/{$course->uuid}")->assertForbidden();
        }

        // What others added is still theirs to change.
        $own = $this->actingAs($local)->postJson("/api/courses/{$course->uuid}/activities", $data)->assertCreated()->assertJsonPath('data.can_edit', true)->json('data.uuid');
        $this->deleteJson("/api/activities/{$own}")->assertNoContent();
        $this->actingAs($super)->deleteJson("/api/activities/{$default}")->assertNoContent();
        $this->actingAs($local)->deleteJson("/api/lessons/{$module->uuid}")->assertNoContent();
    }

    public function test_teachers_only_change_sections_they_added(): void
    {
        [$one, $two] = User::factory()->teacher()->count(2)->create();
        $course = $this->course($one);
        $first = $this->firstClass($course);
        $second = $this->classOf($course, $two);
        $module = $course->lessons()->create(['title' => 'One', 'position' => 1]);
        $data = ['type' => 'text', 'title' => 'Read', 'instructions' => 'Text', 'lesson_uuid' => $module->uuid];
        $url = "/api/courses/{$course->uuid}/activities";

        // Without a class it is only added, so there is no due date to enter yet.
        $quiz = $this->actingAs(User::factory()->admin()->create())->postJson($url, ['title' => 'Quiz', 'max_score' => 10, 'lesson_uuid' => $module->uuid])->assertCreated()->assertJsonPath('data.given_at', null)->json('data.uuid');
        $mine = $this->actingAs($one)->postJson($url, [...$data, 'class_uuid' => $first->uuid])->assertCreated()->assertJsonPath('data.can_edit', true)->json('data.uuid');
        $this->putJson("/api/activities/{$mine}", ['title' => 'Read this'])->assertOk()->assertJsonPath('data.title', 'Read This');
        $this->putJson("/api/activities/{$quiz}", ['title' => 'X'])->assertForbidden();
        $this->deleteJson("/api/activities/{$quiz}")->assertForbidden();
        $this->putJson("/api/classes/{$first->uuid}/activities/{$quiz}", ['is_given' => true, 'due_at' => now()->addDay()->toISOString()])->assertOk();
        $elsewhere = $this->activity($this->course($one), ['title' => 'Other course']);
        $this->putJson("/api/classes/{$first->uuid}/activities/{$elsewhere->uuid}", ['is_given' => true, 'due_at' => now()->toISOString()])->assertNotFound();

        // Another class uses it now, so its teacher can't take it away from them.
        $this->actingAs($two)->putJson("/api/classes/{$second->uuid}/activities/{$mine}", ['is_given' => true])->assertOk();
        $this->assertNotEmpty($this->actingAs($one)->deleteJson("/api/activities/{$mine}")->assertStatus(422)->json('message'));
        $this->actingAs($two)->putJson("/api/classes/{$second->uuid}/activities/{$mine}", ['is_given' => false])->assertOk();
        $this->actingAs(User::factory()->admin()->create())->deleteJson("/api/activities/{$mine}")->assertNoContent();
        $own = $this->actingAs($one)->postJson($url, [...$data, 'class_uuid' => $first->uuid])->json('data.uuid');
        $this->deleteJson("/api/activities/{$own}")->assertNoContent();

        // Someone who has no class in the course anymore can't change it.
        $left = $this->postJson($url, [...$data, 'class_uuid' => $first->uuid])->json('data.uuid');
        $first->update(['teacher_id' => null]);
        $this->putJson("/api/activities/{$left}", ['title' => 'X'])->assertForbidden();
    }

    public function test_classes_have_times(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create();
        $course = $this->course($teacher, [], 'Cooking');
        $this->firstClass($course)->delete();
        $url = "/api/courses/{$course->uuid}/classes";
        $this->actingAs(User::factory()->admin('school_admin')->create());
        $room = Room::create(['school_id' => UserFactory::school()->id, 'name' => 'Room 3', 'rows_count' => 1, 'columns_count' => 2, 'chairs' => ['1-1', '1-2']]);
        // The course has 3 units, so two times take 1 hour 30 minutes each.
        $time = fn (int $day, string $from, ?Room $room = null) => ['day' => $day, 'starts_at' => $from, 'room_uuid' => $room?->uuid];
        $shown = fn (int $day, string $from, string $to, ?Room $room = null) => ['day' => $day, 'starts_at' => $from, 'ends_at' => $to, 'room' => $room?->name, 'room_uuid' => $room?->uuid];
        [$monday, $saturday] = [$time(1, '08:00', $room), $time(6, '13:00')];
        $both = [$shown(1, '08:00', '09:30', $room), $shown(6, '13:00', '14:30')];

        // An end that is sent doesn't count.
        $uuid = $this->postJson($url, ['year' => 1, 'teacher_uuid' => $teacher->uuid, 'schedules' => [[...$saturday, 'ends_at' => '13:30'], $monday]])->assertCreated()->assertJsonPath('data.schedules', $both)->json('data.uuid');
        $save = fn (mixed $schedules) => $this->putJson("/api/classes/{$uuid}", ['schedules' => $schedules]);
        foreach ([
            ['day', $time(7, '08:00'), 'Choose a day.'], ['day', $time(0, '08:00'), 'Choose a day.'], ['starts_at', $time(1, '8 AM'), 'Enter when it starts.'], ['starts_at', $time(1, ''), 'Enter when it starts.'],
            ['room_uuid', [...$time(1, '13:00'), 'room_uuid' => 'Room 3'], 'Choose a room of this school.'],
        ] as [$field, $wrong, $message]) {
            $save([$monday, $wrong])->assertStatus(422)->assertJsonPath('errors', ["schedules.1.{$field}" => [$message]]);
        }
        $save(array_fill(0, 15, $monday))->assertJsonValidationErrors('schedules');
        $save([$monday, $saturday, $time(1, '08:30')])->assertJsonPath('errors', ['schedules.2.starts_at' => ['This overlaps with another time on Monday.']]);
        // A new class with a wrong time isn't added at all.
        $this->postJson($url, ['year' => 1, 'schedules' => [$monday, $monday]])->assertStatus(422);
        $this->assertDatabaseCount('classes', 1);

        // Left out they stay. Right after each other is fine.
        $this->putJson("/api/classes/{$uuid}", ['teacher_uuid' => $teacher->uuid])->assertOk()->assertJsonPath('data.schedules', $both);
        $two = [$both[0], $shown(1, '09:30', '11:00')];
        $save([$time(1, '09:30'), $monday])->assertOk()->assertJsonPath('data.schedules', $two);

        // Everyone who sees the class sees when it meets.
        $this->postJson("/api/classes/{$uuid}/students", ['student_uuids' => [$student->uuid]])->assertOk();
        $this->getJson('/api/classes')->assertJsonPath('data.0.schedules', $two);
        foreach ([$teacher, $student] as $person) {
            $this->actingAs($person)->getJson("/api/courses/{$course->uuid}")->assertOk()->assertJsonPath('data.class.schedules', $two)->assertJsonPath('data.classes.0.schedules.0.room', 'Room 3');
        }
        $this->actingAs($teacher);
        $save([])->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $save([])->assertOk()->assertJsonPath('data.schedules', []);
    }

    public function test_the_times_of_many_classes_take_one_query(): void
    {
        $course = $this->course(User::factory()->teacher()->create());
        $this->actingAs(User::factory()->admin()->create());
        $count = function (string $url) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson($url)->assertOk();

            return count(DB::getQueryLog());
        };
        $room = Room::create(['school_id' => UserFactory::school()->id, 'name' => 'Room 3', 'rows_count' => 1, 'columns_count' => 1, 'chairs' => ['1-1']]);
        $this->firstClass($course)->schedules()->create(['day' => 1, 'starts_at' => '10:00', 'ends_at' => '11:00', 'room_id' => $room->id]);
        $urls = ['/api/classes', '/api/courses', "/api/courses/{$course->uuid}"];
        $before = array_map($count, $urls);
        foreach (range(1, 6) as $day) {
            $this->classOf($course, User::factory()->teacher()->create())->schedules()->create(['day' => $day, 'starts_at' => '08:00', 'ends_at' => '09:00', 'room_id' => $room->id]);
        }
        $this->assertSame($before, array_map($count, $urls));
    }
}

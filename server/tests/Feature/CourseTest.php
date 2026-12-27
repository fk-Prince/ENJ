<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CourseTest extends TestCase
{
    public function test_everyone_sees_only_their_own_courses(): void
    {
        [$a, $b] = User::factory()->teacher()->count(2)->create();
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        $welding = $this->course($a, [$ana], 'Welding');
        $cooking = $this->course($b, [$ben], 'Cooking');

        foreach ([[$ana, ['Welding']], [$a, ['Welding']], [$b, ['Cooking']], [User::factory()->create(), []], [User::factory()->admin()->create(), ['Cooking', 'Welding']]] as [$user, $titles]) {
            $this->assertSame($titles, $this->actingAs($user)->getJson('/api/courses')->assertOk()->json('data.*.title'));
        }
        $this->actingAs($ana)->getJson("/api/courses/{$welding->uuid}")->assertOk();
        $this->actingAs($ana)->getJson("/api/courses/{$cooking->uuid}")->assertForbidden();
        $this->actingAs($b)->getJson("/api/classes/{$this->firstClass($welding)->uuid}/students")->assertForbidden();
    }

    public function test_progress_and_the_completed_tab(): void
    {
        $teacher = User::factory()->teacher()->create(['first_name' => 'Maria', 'last_name' => 'Santos', 'email' => 'maria@enj.example']);
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        $course = $this->course($teacher, [$ana, $ben]);
        $this->course($teacher, [$ana], 'Empty course');

        $this->actingAs(User::factory()->admin()->create());
        $first = $this->postJson("/api/courses/{$course->uuid}/lessons", ['title' => 'One'])->assertCreated()->assertJsonPath('data.position', 1)->json('data.uuid');
        $second = $this->postJson("/api/courses/{$course->uuid}/lessons", ['title' => 'Two'])->assertJsonPath('data.position', 2)->json('data.uuid');
        $class = ['class_uuid' => $this->firstClass($course)->uuid];
        $add = fn (array $data) => $this->postJson("/api/courses/{$course->uuid}/activities", [...$class, ...$data])->assertCreated()->json('data.uuid');
        $reading = $add(['type' => 'text', 'title' => 'Read this', 'instructions' => 'Text', 'lesson_uuid' => $first]);
        $handout = $add(['type' => 'handout', 'title' => 'Handout', 'instructions' => 'Text', 'lesson_uuid' => $second]);
        $quiz = $add(['title' => 'Quiz', 'due_at' => now()->addDay()->toISOString(), 'lesson_uuid' => $second]);

        $this->actingAs($ana);
        $this->getJson("/api/courses/{$course->uuid}")->assertJsonPath('data.activities.0.is_opened', false);
        $this->postJson("/api/courses/{$course->uuid}/views", ['activity_uuid' => $reading])->assertOk();
        $this->getJson("/api/courses/{$course->uuid}")->assertJsonPath('data.activities.0.is_opened', true)->assertJsonPath('data.activities.0.is_finished', false)->assertJsonPath('data.lessons.0.parts_done', 0);
        $this->postJson("/api/activities/{$quiz}/finish")->assertStatus(422);
        $this->postJson("/api/activities/{$reading}/finish")->assertNoContent();
        $this->postJson("/api/activities/{$reading}/finish")->assertNoContent();
        $this->postJson("/api/activities/{$handout}/finish")->assertNoContent();
        $this->getJson("/api/courses/{$course->uuid}")->assertJsonPath('data.lessons.1.parts_done', 1)->assertJsonPath('data.lessons.1.parts_total', 2)
            ->assertJsonPath('data.activities.0.is_finished', true);
        $this->getJson('/api/courses?search=wel')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.lessons_done', 1)->assertJsonPath('data.0.lessons_total', 2)
            ->assertJsonPath('data.0.next_lesson.title', 'Two')->assertJsonPath('data.0.next_activity.title', 'Quiz');
        $this->getJson('/api/courses?search=santos')->assertJsonCount(2, 'data');
        $this->getJson('/api/courses?status=completed')->assertJsonCount(0, 'data');

        $this->postJson("/api/activities/{$quiz}/submissions", ['file' => UploadedFile::fake()->createWithContent('a.txt', 'a')])->assertCreated();
        $this->getJson('/api/courses?status=completed')->assertJsonCount(1, 'data')->assertJsonPath('data.0.is_completed', true);
        $this->getJson('/api/courses?status=enrolled')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Empty Course');
        $this->actingAs($ben)->getJson('/api/courses')->assertJsonPath('data.0.lessons_done', 0);

        $this->actingAs($ana)->deleteJson("/api/activities/{$handout}/finish")->assertNoContent();
        $this->getJson('/api/courses?status=completed')->assertJsonCount(0, 'data');
        $data = $this->getJson("/api/courses/{$course->uuid}")->assertJsonPath('data.lessons.0.parts_done', 1)->assertJsonPath('data.lessons.1.parts_done', 1)->json('data');
        $this->assertNotNull($data['enrolled_at']);
    }

    public function test_admins_change_modules_and_the_teacher_changes_activities(): void
    {
        [$teacher, $other] = User::factory()->teacher()->count(2)->create();
        $student = User::factory()->student()->create();
        $course = $this->course($teacher, [$student]);
        $lesson = $course->lessons()->create(['title' => 'One', 'position' => 1]);
        $activity = $this->activity($course, ['title' => 'Quiz', 'due_at' => now()->addDay()]);

        foreach ([$other, $student] as $user) {
            $this->actingAs($user);
            $this->postJson("/api/courses/{$course->uuid}/lessons", ['title' => 'X'])->assertForbidden();
            $this->putJson("/api/lessons/{$lesson->uuid}", ['title' => 'X'])->assertForbidden();
            $this->deleteJson("/api/lessons/{$lesson->uuid}")->assertForbidden();
            $this->putJson("/api/activities/{$activity->uuid}", ['title' => 'X'])->assertForbidden();
            $this->getJson("/api/activities/{$activity->uuid}/submissions")->assertForbidden();
        }
        $text = $this->activity($course, ['type' => 'text', 'title' => 'Read', 'instructions' => 'Text', 'lesson_id' => $lesson->id, 'max_score' => null]);
        $this->actingAs($teacher)->postJson("/api/activities/{$text->uuid}/finish")->assertForbidden();
        $this->actingAs(User::factory()->student()->create())->postJson("/api/activities/{$text->uuid}/finish")->assertForbidden();
        $new = ['title' => 'New', 'due_at' => now()->addDay()->toISOString(), 'lesson_uuid' => $lesson->uuid];
        $this->actingAs($other)->postJson("/api/courses/{$course->uuid}/activities", $new)->assertForbidden();
        $this->actingAs($student)->postJson("/api/courses/{$course->uuid}/activities", $new)->assertForbidden();
        $this->actingAs($teacher)->postJson('/api/courses', [])->assertForbidden();
        $this->putJson("/api/lessons/{$lesson->uuid}", ['title' => 'New'])->assertForbidden();
        $this->postJson("/api/courses/{$course->uuid}/lessons", ['title' => 'New'])->assertForbidden();
        $this->postJson("/api/courses/{$course->uuid}/activities", [...$new, 'class_uuid' => $this->firstClass($course)->uuid])->assertCreated();

        $this->actingAs(User::factory()->admin()->create())->putJson("/api/lessons/{$lesson->uuid}", ['title' => 'New'])->assertOk()->assertJsonPath('data.title', 'New');
        $this->postJson("/api/courses/{$course->uuid}/activities", [...$new, 'class_uuid' => $this->firstClass($course)->uuid])->assertCreated();
    }

    public function test_admins_manage_courses_and_enrollment(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create();
        $this->term();
        $this->actingAs(User::factory()->admin()->create());
        $data = ['code' => 'COOK', 'title' => 'Cooking', 'programs' => [$this->program()->uuid]];
        $uuid = $this->postJson('/api/courses', [...$data, 'cover' => $this->webp()])->assertCreated()->json('data.uuid');
        $cover = Course::firstWhere('uuid', $uuid)->cover_path;
        $this->disk('public')->assertExists($cover);
        $this->postJson('/api/courses', $data)->assertJsonValidationErrors('code');
        $this->putJson("/api/courses/{$uuid}", ['code' => 'COOK', 'title' => 'Cookery'])->assertOk()->assertJsonPath('data.title', 'Cookery');

        $class = $this->postJson("/api/courses/{$uuid}/classes", ['year' => 1, 'teacher_uuid' => $teacher->uuid])->assertCreated()->json('data.uuid');
        $students = "/api/classes/{$class}/students";
        $this->postJson($students, ['student_uuids' => [$teacher->uuid]])->assertJsonValidationErrors('student_uuids');
        $this->postJson($students, ['student_uuids' => [$student->uuid]])->assertExactJson(['enrolled' => 1]);
        $this->postJson($students, ['student_uuids' => [$student->uuid]])->assertExactJson(['enrolled' => 0]);
        $this->assertSame('You are now in class 1A of Cookery', $student->notifications()->sole()->text);
        $this->deleteJson("{$students}/{$student->uuid}")->assertNoContent();
        $this->getJson($students)->assertJsonCount(0, 'data');

        $this->deleteJson("/api/courses/{$uuid}")->assertNoContent();
        $this->disk('public')->assertMissing($cover);
    }

    public function test_a_class_can_get_its_teacher_later(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create();

        $uuid = $this->actingAs($admin)->postJson('/api/courses', ['code' => 'COOK', 'title' => 'Cooking', 'programs' => [$this->program()->uuid]])->assertCreated()->json('data.uuid');
        // Everything that shows a course works without a class.
        $this->getJson('/api/courses?search=cook')->assertJsonPath('data.0.classes', []);
        $this->getJson("/api/courses/{$uuid}")->assertOk()->assertJsonPath('data.classes', [])->assertJsonPath('data.class', null);
        $this->postJson("/api/courses/{$uuid}/views")->assertOk()->assertJsonCount(1, 'data');

        $url = "/api/courses/{$uuid}/classes";
        $this->term();
        foreach ([$student, User::factory()->admin()->create()] as $person) {
            $this->postJson($url, ['year' => 1, 'teacher_uuid' => $person->uuid])->assertJsonValidationErrors('teacher_uuid');
        }
        $class = $this->postJson($url, ['year' => 1])->assertCreated()->assertJsonPath('data.teacher', null)->json('data.uuid');
        $this->postJson("/api/classes/{$class}/students", ['student_uuids' => [$student->uuid]])->assertOk();

        // And with a class that has no teacher.
        $this->getJson('/api/courses?search=cook')->assertJsonPath('data.0.classes.0.teacher', null)->assertJsonPath('data.0.classes.0.students_count', 1);
        $this->getJson("/api/courses/{$uuid}")->assertOk()->assertJsonPath('data.class.teacher', null);
        $this->getJson("/api/profiles/{$student->uuid}")->assertOk()->assertJsonPath('data.courses.0.classes.0.teacher', null);
        $this->actingAs($student)->getJson("/api/courses/{$uuid}")->assertOk();
        $this->getJson('/api/teachers')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($teacher)->getJson("/api/courses/{$uuid}")->assertForbidden();

        $this->actingAs($admin)->putJson("/api/classes/{$class}", ['teacher_uuid' => $teacher->uuid])->assertOk()->assertJsonPath('data.teacher.uuid', $teacher->uuid);
        $this->putJson("/api/classes/{$class}", [])->assertJsonPath('data.teacher.uuid', $teacher->uuid)->assertJsonPath('data.code', '1A');
        $this->actingAs($teacher)->getJson("/api/courses/{$uuid}")->assertOk();
        $this->actingAs($student)->getJson('/api/teachers')->assertJsonCount(1, 'data');

        $this->actingAs($admin)->putJson("/api/classes/{$class}", ['teacher_uuid' => ''])->assertOk()->assertJsonPath('data.teacher', null);
    }

    public function test_due_dates_are_school_time_and_stay_put(): void
    {
        $this->travelTo('2026-12-26 20:00:00'); // UTC. In Manila it is already the 27th.
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create();
        $course = $this->course($teacher, [$student]);

        $this->actingAs($teacher);
        $in = ['lesson_uuid' => $course->lessons()->create(['title' => 'One', 'position' => 1])->uuid, 'class_uuid' => $this->firstClass($course)->uuid];
        $uuid = $this->postJson("/api/courses/{$course->uuid}/activities", ['title' => 'Quiz', 'due_at' => '2026-12-27 23:59', ...$in])
            ->assertJsonPath('data.due_at', '2026-12-27T15:59:00.000000Z')->json('data.uuid');
        $this->putJson("/api/activities/{$uuid}", ['title' => 'Quiz 1', 'class_uuid' => $in['class_uuid']])->assertJsonPath('data.due_at', '2026-12-27T15:59:00.000000Z');
        $this->postJson("/api/courses/{$course->uuid}/activities", ['title' => 'Offset', 'due_at' => '2026-12-28T08:00:00+08:00', ...$in])->assertJsonPath('data.due_at', '2026-12-28T00:00:00.000000Z');
        $this->activity($course, ['title' => 'Yesterday', 'due_at' => '2026-12-26 23:59']);

        $this->assertSame(['Quiz 1', 'Offset'], $this->actingAs($student)->getJson('/api/activities')->json('data.*.title'));
    }

    public function test_courses_have_units_and_prerequisites(): void
    {
        $teacher = User::factory()->teacher()->create();
        $student = User::factory()->student()->create();
        $this->actingAs(User::factory()->admin('school_admin')->create());
        $data = ['programs' => [$this->program()->uuid]];
        $add = fn (string $code, string $title, array $more = []) => $this->postJson('/api/courses', ['code' => $code, 'title' => $title, ...$data, ...$more]);

        $one = $add('CP1', 'Computer Programming 1')->assertCreated()->assertJsonPath('data.units', 3)->assertJsonPath('data.prerequisites', [])->json('data.uuid');
        $two = $add('CP2', 'Computer Programming 2', ['units' => 4.5, 'prerequisite_uuids' => [$one]])->assertCreated()->assertJsonPath('data.units', 4.5)
            ->assertJsonPath('data.prerequisites', [['uuid' => $one, 'code' => 'CP1', 'title' => 'Computer Programming 1']])->json('data.uuid');
        $three = $add('CP3', 'Computer Programming 3', ['units' => '1.5', 'prerequisite_uuids' => [$two]])->assertCreated()->assertJsonPath('data.units', 1.5)->json('data.uuid');
        foreach ([0, 0.4, 10, 1.25, 'many', ''] as $units) {
            $add('X', 'X', ['units' => $units])->assertJsonValidationErrors('units');
        }
        $add('X', 'X', ['units' => 1.25])->assertJsonPath('errors.units.0', 'Use whole or half units, like 3 or 1.5.');

        // Not itself, not twice, and no circles, also not longer ones.
        $first = fn (string $course, mixed $uuids) => $this->putJson("/api/courses/{$course}", ['prerequisite_uuids' => $uuids]);
        $first($one, [$one])->assertJsonPath('errors', ['prerequisite_uuids.0' => ["A course can't come before itself."]]);
        $first($three, [$one, $one])->assertJsonValidationErrors('prerequisite_uuids.0');
        $first($three, ['nothing'])->assertJsonValidationErrors('prerequisite_uuids.0');
        $first($one, [$two])->assertStatus(422)->assertJsonPath('errors.prerequisite_uuids.0', 'Computer Programming 2 already needs Computer Programming 1 first.');
        $this->putJson("/api/courses/{$one}", ['title' => 'Renamed', 'prerequisite_uuids' => [$three]])->assertStatus(422)->assertJsonPath('errors.prerequisite_uuids.0', 'Computer Programming 3 already needs Renamed first.');
        $this->assertDatabaseHas('courses', ['uuid' => $one, 'title' => 'Computer Programming 1']);
        $first($three, [$one, $two])->assertOk()->assertJsonPath('data.prerequisites.*.code', ['CP1', 'CP2']);

        // Leaving it out keeps them. One that became inactive can stay, but not be added.
        Course::where('uuid', $one)->update(['is_active' => false]);
        $this->putJson("/api/courses/{$three}", ['units' => 2])->assertOk()->assertJsonCount(2, 'data.prerequisites');
        $first($three, [$one])->assertOk()->assertJsonCount(1, 'data.prerequisites');
        $first($add('CP4', 'Computer Programming 4')->json('data.uuid'), [$one])->assertJsonPath('errors', ['prerequisite_uuids.0' => ['This course is inactive or gone. Choose another one.']]);
        $first($three, null)->assertOk()->assertJsonPath('data.prerequisites', []);

        $this->getJson('/api/courses?search=programming+2')->assertJsonPath('data.0.units', 4.5)->assertJsonPath('data.0.prerequisites.0.code', 'CP1');
        $this->getJson("/api/courses/{$two}")->assertJsonPath('data.prerequisites.0.code', 'CP1');
        // Teachers and students see the units only.
        $this->classOf(Course::firstWhere('uuid', $two), $teacher, [$student]);
        foreach ([$teacher, $student] as $person) {
            $this->actingAs($person)->getJson('/api/courses')->assertJsonPath('data.0.units', 4.5)->assertJsonMissingPath('data.0.prerequisites');
            $this->getJson("/api/courses/{$two}")->assertOk()->assertJsonPath('data.units', 4.5)->assertJsonMissingPath('data.prerequisites');
        }
    }

    private function webp(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('cover.webp', file_get_contents(database_path('seeders/covers/course-math-800.webp')));
    }
}

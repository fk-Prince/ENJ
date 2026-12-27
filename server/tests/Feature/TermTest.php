<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseClass;
use App\Models\School;
use App\Models\User;
use App\Repository\ActivityRepository;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** School years and semesters: closed ones are only there to look at, and a course can be taken again in a new one. */
class TermTest extends TestCase
{
    private function work(string $text = 'a'): array
    {
        return ['file' => UploadedFile::fake()->createWithContent('a.txt', $text)];
    }

    public function test_admins_manage_terms(): void
    {
        $teacher = User::factory()->teacher()->create();
        $this->actingAs(User::factory()->admin('school_admin')->create());
        $data = ['name' => '2026-2027', 'starts_on' => '2026-06-01', 'ends_on' => '2027-05-31'];

        $course = Course::create(['code' => 'W', 'title' => 'Welding']);
        $this->postJson("/api/courses/{$course->uuid}/classes", ['year' => 1])->assertJsonPath('errors.term_uuid.0', 'Add a term first.');
        $year = $this->postJson('/api/terms', $data)->assertCreated()->assertJson(['data' => [...$data, 'is_open' => true, 'classes_count' => 0]])->json('data.uuid');
        $this->postJson('/api/terms', $data)->assertJsonValidationErrors('name');
        $this->postJson('/api/terms', [...$data, 'name' => 'X', 'ends_on' => '2026-06-01'])->assertJsonValidationErrors('ends_on');
        $this->postJson('/api/terms', ['name' => 'X', 'starts_on' => 'June'])->assertJsonValidationErrors(['starts_on', 'ends_on']);
        // One date is checked against the other one that is there.
        $this->putJson("/api/terms/{$year}", ['ends_on' => '2026-01-01'])->assertJsonValidationErrors('ends_on');
        $this->putJson("/api/terms/{$year}", ['name' => 'School year 2026'])->assertOk()->assertJsonPath('data.starts_on', '2026-06-01');
        $older = $this->postJson('/api/terms', ['name' => 'Older', 'starts_on' => '2025-06-01', 'ends_on' => '2026-05-31'])->json('data.uuid');
        $this->assertSame([$year, $older], $this->getJson('/api/terms')->json('data.*.uuid'));

        // New classes go in the open term of today, also when the next one is there already.
        $this->travelTo('2026-12-01 08:00:00');
        $next = $this->postJson('/api/terms', ['name' => 'Next', 'starts_on' => '2027-06-01', 'ends_on' => '2028-05-31'])->assertCreated()->json('data.uuid');
        $this->postJson("/api/courses/{$course->uuid}/classes", ['year' => 1, 'teacher_uuid' => $teacher->uuid])->assertCreated()->assertJsonPath('data.term.uuid', $year);
        $this->assertNotEmpty($this->deleteJson("/api/terms/{$year}")->assertStatus(422)->json('message'));
        $this->deleteJson("/api/terms/{$older}")->assertNoContent();
        $this->deleteJson("/api/terms/{$next}")->assertNoContent();
        $this->putJson("/api/terms/{$year}", ['is_open' => false])->assertOk()->assertJsonPath('data.is_open', false);
        $this->postJson("/api/courses/{$course->uuid}/classes", ['year' => 1])->assertJsonValidationErrors('term_uuid');
        $this->postJson("/api/courses/{$course->uuid}/classes", ['year' => 1, 'term_uuid' => $year])->assertJsonValidationErrors('term_uuid');
    }

    public function test_a_closed_term_is_only_there_to_look_at(): void
    {
        $teacher = User::factory()->teacher()->create();
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        $course = $this->course($teacher, [$ana]);
        $class = $this->firstClass($course);
        $lab = $this->activity($course, ['title' => 'Lab', 'due_at' => now()->addDay()]);
        $text = $this->activity($course, ['title' => 'Text', 'type' => 'text', 'max_score' => null]);
        $sent = $this->actingAs($ana)->postJson("/api/activities/{$lab->uuid}/submissions", $this->work())->assertCreated()->json('data');
        $this->postJson("/api/activities/{$text->uuid}/finish")->assertNoContent();
        $this->getJson("/api/courses/{$course->uuid}")->assertJsonPath('data.class.can_work', true);

        $this->term()->update(['is_open' => false]);
        foreach (['POST' => ["{$lab->uuid}/submissions", "{$text->uuid}/finish"], 'DELETE' => ["{$text->uuid}/finish"]] as $method => $addresses) {
            foreach ($addresses as $address) {
                $this->assertStringContainsString('2026-2027 is closed', $this->json($method, "/api/activities/{$address}", $this->work('b'))->assertStatus(422)->json('message'));
            }
        }
        $this->getJson("/api/courses/{$course->uuid}")->assertOk()->assertJsonPath('data.class.can_work', false)->assertJsonPath('data.class.term.is_open', false)->assertJsonCount(2, 'data.activities');
        $this->getJson("/api/activities/{$lab->uuid}")->assertOk()->assertJsonPath('data.submission.uuid', $sent['uuid']);
        $this->getJson("/api/files/{$sent['file']['uuid']}/download")->assertOk();
        $this->getJson('/api/activities')->assertJsonCount(0, 'data');

        // The teacher can still finish grading.
        $this->actingAs($teacher)->getJson("/api/activities/{$lab->uuid}/submissions")->assertJsonCount(1, 'data');
        $this->patchJson("/api/submissions/{$sent['uuid']}", ['score' => 90])->assertOk();
        $this->actingAs($ana)->getJson("/api/courses/{$course->uuid}")->assertJsonPath('data.activities.0.submission.score', 90);

        foreach (['school_registrar', 'super_admin'] as $role) {
            $this->actingAs(User::factory()->admin($role)->create());
            $this->assertStringContainsString('closed', $this->postJson("/api/classes/{$class->uuid}/students", ['student_uuids' => [$ben->uuid]])->assertStatus(422)->json('message'));
            $this->deleteJson("/api/classes/{$class->uuid}/students/{$ana->uuid}")->assertStatus(422);
            $this->postJson('/api/enrollments', ['student_uuids' => [$ben->uuid], 'class_uuids' => [$class->uuid]])->assertJsonValidationErrors('class_uuids');
            $this->getJson("/api/classes/{$class->uuid}/students")->assertJsonCount(1, 'data');
        }
    }

    public function test_taking_a_course_again_starts_from_zero(): void
    {
        [$first, $second] = User::factory()->teacher()->count(2)->create();
        $ana = User::factory()->student()->create();
        $course = $this->course($first, [$ana]);
        $old = $this->firstClass($course);
        $lab = $this->activity($course, ['title' => 'Lab', 'due_at' => now()->addDay()]);
        $text = $this->activity($course, ['title' => 'Text', 'type' => 'text', 'max_score' => null]);
        $before = $this->actingAs($ana)->postJson("/api/activities/{$lab->uuid}/submissions", $this->work('first'))->assertCreated()->json('data.uuid');
        $this->postJson("/api/activities/{$text->uuid}/finish")->assertNoContent();
        $this->getJson('/api/courses?status=completed')->assertJsonCount(1, 'data');
        $this->actingAs($first)->patchJson("/api/submissions/{$before}", ['score' => 40])->assertOk();

        $new = $this->classOf($course, $second, [$ana], $this->term('2027-2028', '2027-06-01'));
        $url = "/api/courses/{$course->uuid}";
        $this->assertSame(2, $ana->classes()->count());
        // Nothing is given to the new class yet, and the old one can't be worked in anymore, although its term is open.
        $this->actingAs($ana)->getJson($url)->assertJsonPath('data.class.uuid', $new->uuid)->assertJsonPath('data.class.can_work', true)->assertJsonCount(0, 'data.activities');
        $this->postJson("/api/activities/{$text->uuid}/finish")->assertForbidden();
        foreach ([$lab, $text] as $activity) {
            app(ActivityRepository::class)->schedule($new, $activity, ['given_at' => now(), 'due_at' => $activity->max_score ? now()->addWeek() : null, 'allow_late' => true]);
        }

        $this->getJson($url)->assertJsonPath('data.classes.0.uuid', $new->uuid)->assertJsonPath('data.classes.1.uuid', $old->uuid)
            ->assertJsonPath('data.activities.0.submission', null)->assertJsonPath('data.activities.1.is_finished', false)->assertJsonPath('data.lessons.0.parts_done', 0);
        $this->getJson('/api/courses?status=completed')->assertJsonCount(0, 'data');
        $after = $this->postJson("/api/activities/{$lab->uuid}/submissions", $this->work('again'))->assertCreated()->json('data.uuid');
        $this->assertNotSame($before, $after);

        // The work of last year is kept, for the student and for the teacher of then.
        $this->getJson("{$url}?class={$old->uuid}")->assertJsonPath('data.class.uuid', $old->uuid)->assertJsonPath('data.class.can_work', false)
            ->assertJsonPath('data.activities.0.submission.uuid', $before)->assertJsonPath('data.activities.0.submission.score', 40)->assertJsonPath('data.activities.1.is_finished', true);
        $this->getJson("/api/activities/{$lab->uuid}")->assertJsonPath('data.submission.uuid', $after);
        $this->actingAs($first)->getJson("/api/activities/{$lab->uuid}/submissions")->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $before);
        $this->patchJson("/api/submissions/{$after}", ['score' => 1])->assertForbidden();
        $this->actingAs($second)->getJson("/api/activities/{$lab->uuid}/submissions")->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $after);
        $this->patchJson("/api/submissions/{$before}", ['score' => 1])->assertForbidden();
    }

    public function test_class_codes_start_again_in_each_term_and_school(): void
    {
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        $teacher = User::factory()->teacher()->create();
        $farTeacher = User::factory()->teacher()->inSchool($far)->create();
        [$term, $next] = [$this->term(), $this->term('2025-2026', '2025-06-01')];
        $course = $this->course($teacher);
        $url = "/api/courses/{$course->uuid}/classes";
        $this->actingAs(User::factory()->admin()->create());
        $class = ['year' => 1, 'school_uuid' => School::firstWhere('code', 'ENJ')->uuid, 'term_uuid' => $term->uuid];

        $this->postJson($url, ['year' => 1])->assertJsonValidationErrors('school_uuid');
        $a = $this->postJson($url, $class)->assertCreated()->assertJsonPath('data.code', '1A')->json('data.uuid');
        $b = $this->postJson($url, [...$class, 'term_uuid' => $next->uuid])->assertCreated()->assertJsonPath('data.code', '1A')->json('data.uuid');
        $this->postJson($url, [...$class, 'school_uuid' => $far->uuid, 'teacher_uuid' => $teacher->uuid])->assertJsonValidationErrors('teacher_uuid');
        $this->postJson($url, [...$class, 'school_uuid' => $far->uuid, 'teacher_uuid' => $farTeacher->uuid])->assertCreated()->assertJsonPath('data.code', '1A');
        // In the term of the other one it gets the next letter.
        $this->putJson("/api/classes/{$b}", ['term_uuid' => $term->uuid])->assertOk()->assertJsonPath('data.term.uuid', $term->uuid)->assertJsonPath('data.code', '1B');

        $this->postJson("/api/classes/{$a}/students", ['student_uuids' => [User::factory()->student()->create()->uuid]])->assertOk();
        $this->putJson("/api/classes/{$a}", ['term_uuid' => $next->uuid])->assertJsonValidationErrors('term_uuid');
        $this->putJson("/api/classes/{$a}", ['school_uuid' => $far->uuid])->assertJsonValidationErrors('school_uuid');
        $this->putJson("/api/classes/{$a}", $class)->assertOk()->assertJsonPath('data.code', '1A');
        $this->assertSame(4, CourseClass::where('course_id', $course->id)->count());
    }
}

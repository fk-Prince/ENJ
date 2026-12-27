<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\CourseClass;
use App\Models\School;
use App\Models\Submission;
use App\Models\User;
use Tests\TestCase;

class KpiTest extends TestCase
{
    private function handIn(Activity $activity, CourseClass $class, User $student, string $when, ?float $score = null): void
    {
        Submission::create([
            'activity_id' => $activity->id, 'student_id' => $student->id, 'term_id' => $class->term_id,
            'submitted_at' => $when, 'score' => $score, 'graded_at' => $score === null ? null : now(),
        ]);
    }

    public function test_the_numbers_are_about_the_own_school_and_the_current_term(): void
    {
        $admin = User::factory()->admin('school_admin')->create();
        $teacher = User::factory()->teacher()->create();
        [$ana, $ben, $cara] = User::factory()->student()->count(3)->create();
        $gone = User::factory()->student()->create(['is_active' => false]);

        $course = $this->course($teacher, [$ana, $ben, $gone]);
        $class = $this->firstClass($course);
        $past = $this->activity($course, ['title' => 'Past', 'max_score' => 50, 'due_at' => now()->subDays(2)]);
        $next = $this->activity($course, ['title' => 'Next', 'max_score' => 10, 'due_at' => now()->addDays(2)]);
        $this->activity($course, ['title' => 'Planned', 'max_score' => 10, 'given_at' => null, 'due_at' => now()->subDay()]);
        $this->activity($course, ['title' => 'Reading', 'type' => 'handout', 'max_score' => null]);
        $this->handIn($past, $class, $ana, now()->subDays(3), 40);
        $this->handIn($past, $class, $ben, now()->subDay(), 30);
        $this->handIn($past, $class, $gone, now()->subDays(3), 1);
        $this->handIn($next, $class, $ana, now()->subHour());

        // An earlier term doesn't count.
        $old = $this->classOf($course, $teacher, [$ana], $this->term('2025-2026', '2025-06-01'));
        $this->handIn($past, $old, $ana, now()->subYear(), 0);

        // Another school.
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        $dan = User::factory()->student()->inSchool($far)->create();
        $other = $this->course(User::factory()->teacher()->inSchool($far)->create(), [$dan], 'Cookery');
        $this->activity($other, ['title' => 'Missed', 'max_score' => 10, 'due_at' => now()->subDay()]);

        $this->actingAs($admin)->getJson('/api/admin/kpis')->assertOk()->assertJsonPath('data.term.name', '2026-2027')->assertJson(['data' => [
            'students_count' => 3, 'enrolled_count' => 2, 'due_count' => 2, 'on_time_count' => 1, 'on_time_percent' => 50,
            'graded_count' => 2, 'average_score' => 70, 'waiting_count' => 1,
        ]]);
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/admin/kpis')->assertJson(['data' => [
            'students_count' => 4, 'enrolled_count' => 3, 'due_count' => 3, 'on_time_count' => 1, 'on_time_percent' => 33, 'average_score' => 70, 'waiting_count' => 1,
        ]]);
        $this->actingAs(User::factory()->admin('school_admin')->inSchool($far)->create())->getJson('/api/admin/kpis')->assertJson(['data' => [
            'students_count' => 1, 'enrolled_count' => 1, 'due_count' => 1, 'on_time_percent' => 0, 'graded_count' => 0, 'average_score' => null, 'waiting_count' => 0,
        ]]);
    }

    public function test_without_a_term_there_is_nothing_to_count(): void
    {
        User::factory()->student()->create();
        $this->actingAs(User::factory()->admin('school_admin')->create())->getJson('/api/admin/kpis')->assertOk()->assertExactJson(['data' => [
            'term' => null, 'students_count' => 1, 'enrolled_count' => 0, 'due_count' => 0, 'on_time_count' => 0, 'on_time_percent' => null,
            'graded_count' => 0, 'average_score' => null, 'waiting_count' => 0,
        ]]);
    }

    public function test_only_admins_see_them(): void
    {
        $this->getJson('/api/admin/kpis')->assertUnauthorized();
        foreach ([User::factory()->admin('school_registrar'), User::factory()->teacher(), User::factory()->student()] as $someone) {
            $this->actingAs($someone->create())->getJson('/api/admin/kpis')->assertForbidden();
        }
    }
}

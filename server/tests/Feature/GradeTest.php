<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseClass;
use App\Models\Program;
use App\Models\Term;
use App\Models\TermEnrollment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The grades a teacher enters, and what the student sees of them and of their program in the portal. */
class GradeTest extends TestCase
{
    private User $teacher;

    private User $ana;

    private User $ben;

    private Course $course;

    private CourseClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->teacher = User::factory()->teacher()->create(['first_name' => 'Maria', 'last_name' => 'Santos']);
        [$this->ana, $this->ben] = [User::factory()->student()->create(['last_name' => 'Abad']), User::factory()->student()->create(['last_name' => 'Bello'])];
        $this->course = $this->course($this->teacher, [$this->ana, $this->ben], 'Networking');
        $this->class = $this->firstClass($this->course);
        $this->class->update(['code' => '1A']);
    }

    private function record(array $grades, ?CourseClass $class = null): TestResponse
    {
        return $this->putJson('/api/classes/'.($class ?? $this->class)->uuid.'/grades', ['grades' => array_map(fn (array $row) => ['student_uuid' => $row[0]->uuid, 'period' => $row[1], 'grade' => $row[2]], $grades)]);
    }

    private function enrollment(User $student, Program $program, ?Term $term = null, string $status = 'enrolled'): TermEnrollment
    {
        return TermEnrollment::create(['student_type' => 'old', 'student_id' => $student->id, 'term_id' => ($term ?? $this->term())->id, 'school_id' => $this->class->school_id, 'program_id' => $program->id, 'year_level' => 1, 'status' => $status]);
    }

    public function test_the_teacher_enters_grades_for_each_period(): void
    {
        $this->actingAs($this->teacher)->getJson("/api/classes/{$this->class->uuid}/grades")->assertOk()
            ->assertJsonPath('data.periods.*.label', ['Prelim', 'Midterm', 'Pre-finals', 'Finals'])
            ->assertJsonPath('data.students.*.uuid', [$this->ana->uuid, $this->ben->uuid])
            ->assertJsonPath('data.students.0.student_number', $this->ana->student->student_number);
        $this->record([[$this->ana, 'prelim', 81.82], [$this->ana, 'midterm', '87.1'], [$this->ben, 'prelim', 0]])->assertOk()
            ->assertJsonPath('data.students.0.grades', ['prelim' => 81.82, 'midterm' => 87.1])->assertJsonPath('data.students.1.grades', ['prelim' => 0]);
        $this->record([[$this->ana, 'prelim', 90], [$this->ana, 'midterm', null]])->assertOk()
            ->assertJsonPath('data.students.0.grades', ['prelim' => 90])->assertJsonPath('data.students.1.grades', ['prelim' => 0]);
        $this->assertSame($this->teacher->id, DB::table('grades')->where('student_id', $this->ana->id)->value('recorded_by'));

        $this->class->update(['code' => '11A']);
        $this->getJson("/api/classes/{$this->class->uuid}/grades")->assertJsonPath('data.periods.*.value', ['quarter_1', 'quarter_2']);
    }

    public function test_wrong_grades_are_refused_and_nothing_is_saved(): void
    {
        $this->actingAs($this->teacher);
        foreach ([-1, 100.01, 88.888, 'A'] as $wrong) {
            $this->record([[$this->ana, 'prelim', 80], [$this->ben, 'prelim', $wrong]])->assertJsonPath('errors', ['grades.1.grade' => ['Enter a grade from 0 to 100, with up to 2 decimals.']]);
        }
        $this->record([[$this->ana, 'quarter_1', 80]])->assertJsonValidationErrors(['grades.0.grade' => 'no grade for this period']);
        $this->record([[$this->ana, 'summer', 80]])->assertJsonValidationErrors('grades.0.period');
        $this->record([[$this->ana, 'prelim', 80], [User::factory()->student()->create(), 'prelim', 80]])->assertJsonValidationErrors(['grades.1.grade' => "isn't in this class anymore"]);
        $this->term()->update(['is_open' => false]);
        $this->record([[$this->ana, 'prelim', 80]])->assertUnprocessable()->assertJsonPath('message', "2026-2027 is closed, so its grades can't change anymore.");
        $this->assertSame(0, DB::table('grades')->count());
    }

    public function test_only_the_teacher_of_the_class_and_admins_get_to_it(): void
    {
        $url = "/api/classes/{$this->class->uuid}/grades";
        foreach ([$this->ana, User::factory()->teacher()->create(), User::factory()->admin('school_registrar')->create(), User::factory()->admin('school_cashier')->create()] as $other) {
            $this->actingAs($other)->getJson($url)->assertForbidden();
            $this->record([[$this->ana, 'prelim', 100]])->assertForbidden();
        }
        $this->actingAs(User::factory()->admin('school_admin')->create());
        $this->record([[$this->ana, 'prelim', 75]])->assertOk();
    }

    public function test_a_term_with_grades_stays(): void
    {
        $this->actingAs($this->teacher);
        $this->record([[$this->ana, 'prelim', 75]])->assertOk();
        $this->class->students()->detach();
        $this->class->delete();
        $this->actingAs(User::factory()->admin()->create())->deleteJson("/api/terms/{$this->class->term->uuid}")->assertUnprocessable()->assertJsonPath('message', 'This term has grades. Close it instead, so everything is kept.');
        $this->assertDatabaseCount('grades', 1);
    }

    public function test_the_student_sees_their_own_grades(): void
    {
        $this->actingAs($this->teacher);
        $this->record([[$this->ana, 'prelim', 81.82], [$this->ben, 'prelim', 66.66]])->assertOk();
        $enrollment = $this->enrollment($this->ana, $this->program());
        $enrollment->classes()->attach($this->class);

        $answer = $this->actingAs($this->ana)->getJson('/api/own-enrollments')->assertOk()
            ->assertJsonPath('data.0.classes.0.grades.*.label', ['Prelim', 'Midterm', 'Pre-finals', 'Finals'])->assertJsonPath('data.0.classes.0.grades.*.grade', [81.82, null, null, null])
            ->assertJsonPath('data.0.classes.0.teacher_photo', ['initials' => 'MS', 'photo_url' => null]);
        $this->assertNotNull($answer->json('data.0.classes.0.grades.0.graded_at'));
        $this->assertStringNotContainsString('66.66', $answer->content());

        // Another class of the course: the grades go along.
        $other = $this->classOf($this->course, $this->teacher);
        $other->update(['code' => '1B']);
        $enrollment->classes()->sync($other);
        $this->getJson('/api/own-enrollments')->assertJsonPath('data.0.classes.0.code', '1B')->assertJsonPath('data.0.classes.0.grades.0.grade', 81.82);
    }

    public function test_the_student_sees_how_far_they_are_in_their_program(): void
    {
        $program = $this->program();
        $this->actingAs($this->ana)->getJson('/api/own-curriculum')->assertOk()->assertExactJson(['data' => ['program' => null, 'units' => null, 'courses' => []]]);
        $before = $this->term('2025-2026', '2025-06-01', false);
        $add = function (string $title, float $units = 3, bool $isActive = true) use ($program): Course {
            $course = Course::create(['code' => fake()->unique()->bothify('S-####'), 'title' => $title, 'units' => $units, 'is_active' => $isActive]);
            $course->programs()->attach($program);

            return $course;
        };
        [$passed, $failed, $credited, $unknown, $open] = [$add('Algebra', 1.5), $add('Biology'), $add('Chemistry'), $add('Drawing'), $add('Zoology', 2)];
        $add('Gone', 3, false);
        $open->prerequisites()->attach($passed);
        $this->course->programs()->attach($program);
        foreach ([[$passed, 'passed'], [$failed, 'failed'], [$unknown, null]] as [$course, $result]) {
            $this->classOf($course, $this->teacher, [$this->ana], $before);
            if ($result) {
                DB::table('subject_results')->insert(['student_id' => $this->ana->id, 'course_id' => $course->id, 'term_id' => $before->id, 'result' => $result]);
            }
        }
        $this->enrollment($this->ana, $this->program('OLD'), $before);
        $this->enrollment($this->ana, $program)->credits()->create(['course_id' => $credited->id, 'title' => 'Something like it', 'grade' => '1.5', 'units' => 3]);

        $this->getJson('/api/own-curriculum')->assertOk()->assertJsonPath('data.program.code', 'BSIT')
            ->assertJsonPath('data.units', ['required' => 15.5, 'taken' => 4.5, 'needed' => 11])
            ->assertJsonPath('data.courses.*.title', ['Algebra', 'Biology', 'Chemistry', 'Drawing', 'Networking', 'Zoology'])
            ->assertJsonPath('data.courses.*.status', ['taken', 'failed', 'taken', 'in_progress', 'in_progress', 'not_taken'])
            ->assertJsonPath('data.courses.5.prerequisites', ['Algebra']);
        $this->actingAs($this->teacher)->getJson('/api/own-curriculum')->assertForbidden();
    }
}

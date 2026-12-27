<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The Classes and Enrollment pages, and the numbers on the first page of the admin area. */
class EnrollmentTest extends TestCase
{
    public function test_the_list_of_classes(): void
    {
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        $maria = User::factory()->teacher()->create(['first_name' => 'Maria', 'last_name' => 'Santos']);
        $elsewhere = User::factory()->teacher()->inSchool($far)->create();
        $welding = $this->course($maria, User::factory()->student()->count(2)->create()->all(), 'Welding');
        $cooking = $this->course($maria, [], 'Cooking');
        $this->classOf($cooking, $elsewhere);
        $this->classOf($welding, $maria, [], $this->term('2025-2026', '2025-06-01', false));
        $this->firstClass($cooking)->update(['teacher_id' => null]);

        $this->actingAs(User::factory()->admin('school_admin')->create());
        $rows = $this->getJson('/api/classes')->assertOk()->assertJsonPath('meta.total', 3)->json('data');
        $this->assertSame([['Cooking', '2026-2027', 0], ['Welding', '2026-2027', 2], ['Welding', '2025-2026', 0]], array_map(fn (array $row) => [$row['course']['title'], $row['term']['name'], $row['students_count']], $rows));
        $this->assertSame([$cooking->code, null, 'ENJ'], [$rows[0]['course']['code'], $rows[0]['teacher'], $rows[0]['school']['code']]);

        $count = fn (string $query) => $this->getJson("/api/classes?{$query}")->assertOk()->json('meta.total');
        $this->assertSame([2, 2, 1], [$count("term={$this->term()->uuid}"), $count("course={$welding->uuid}"), $count('without_teacher=1')]);
        $this->assertSame([2, 1, 2, 1, 0], [$count('search=santos'), $count('search=cook'), $count("search={$welding->code}"), $count("search={$this->firstClass($welding)->code}"), $count('search=%25')]);
        $this->assertSame([0, 3], [$count("school={$far->uuid}"), $count('school=&term=&search=&without_teacher=')]);
        // Those of one teacher, only at schools this person looks after.
        $this->assertSame([2, 0], [$count("teacher={$maria->uuid}"), $count("teacher={$elsewhere->uuid}")]);
        $this->getJson('/api/classes?teacher=x')->assertJsonValidationErrors('teacher');

        $this->actingAs(User::factory()->admin()->create());
        $this->assertSame([4, 1], [$count(''), $count("school={$far->uuid}")]);
    }

    public function test_many_students_are_enrolled_in_many_classes(): void
    {
        $teacher = User::factory()->teacher()->create();
        [$ana, $ben, $cy] = User::factory()->student()->count(3)->create();
        $welding = $this->course($teacher, [$ana], 'Welding');
        $old = $this->firstClass($welding);
        $new = $this->classOf($welding, $teacher, [$ben]);
        $cooking = $this->firstClass($this->course($teacher, [], 'Cooking'));
        $data = ['student_uuids' => [$ana->uuid, $ben->uuid, $cy->uuid], 'class_uuids' => [$new->uuid, $cooking->uuid]];

        // Ana moves, Ben is in one of them already.
        $this->actingAs(User::factory()->admin('school_registrar')->create())->postJson('/api/enrollments', $data)->assertOk()->assertExactJson(['enrolled' => 4, 'moved' => 1]);
        $this->assertSame([0, 3, 3], [$old->students()->count(), $new->students()->count(), $cooking->students()->count()]);
        $this->assertEqualsCanonicalizing(["You are now in class {$new->code} of Welding", "You are now in class {$cooking->code} of Cooking"], $ana->notifications()->pluck('text')->all());
        $this->assertSame(["You are now in class {$cooking->code} of Cooking"], $ben->notifications()->pluck('text')->all());

        $this->postJson('/api/enrollments', $data)->assertExactJson(['enrolled' => 0, 'moved' => 0]);
        $this->assertSame(2, $cy->notifications()->count());
        $this->postJson("/api/classes/{$old->uuid}/students", ['student_uuids' => [$ana->uuid, $ben->uuid]])->assertExactJson(['enrolled' => 2]);
        $this->deleteJson("/api/classes/{$old->uuid}/students/{$ana->uuid}")->assertNoContent();
        $this->assertSame([$cooking->id], $ana->classes()->pluck('classes.id')->all());
    }

    public function test_a_whole_grade_takes_few_queries(): void
    {
        $teacher = User::factory()->teacher()->create();
        $classes = collect(range(1, 8))->map(fn () => $this->firstClass($this->course($teacher)));
        $students = User::factory()->student()->count(40)->create();
        $this->actingAs(User::factory()->admin()->create());

        DB::enableQueryLog();
        $this->postJson('/api/enrollments', ['student_uuids' => $students->pluck('uuid')->all(), 'class_uuids' => $classes->pluck('uuid')->all()])->assertExactJson(['enrolled' => 320, 'moved' => 0]);
        $this->assertLessThan(30, count(DB::getQueryLog()));
        $this->assertSame(320, DB::table('notifications')->count());
    }

    public function test_wrong_enrollments_are_refused(): void
    {
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        $teacher = User::factory()->teacher()->create();
        $ana = User::factory()->student()->create();
        $stranger = User::factory()->student()->inSchool($far)->create();
        $welding = $this->course($teacher);
        $a = $this->firstClass($welding);
        $b = $this->classOf($welding, $teacher);
        $semester = $this->classOf($this->course($teacher), $teacher, [], $this->term('Semester 2', '2026-11-01'));
        $closed = $this->classOf($welding, $teacher, [], $this->term('2025-2026', '2025-06-01', false));
        $foreign = $this->classOf($this->course($teacher), User::factory()->teacher()->inSchool($far)->create());
        $enroll = fn (array $students, array $classes) => $this->postJson('/api/enrollments', ['student_uuids' => array_column($students, 'uuid'), 'class_uuids' => array_column($classes, 'uuid')]);

        $this->actingAs(User::factory()->admin()->create());
        foreach ([[$a, $b], [$a, $semester], [$closed], [$a, $foreign], [$foreign]] as $classes) {
            $enroll([$ana], $classes)->assertJsonValidationErrors('class_uuids');
        }
        $enroll([$ana, $stranger], [$a])->assertJsonValidationErrors('class_uuids');
        $enroll([$ana, $teacher], [$a])->assertJsonValidationErrors('student_uuids');
        $enroll([], [])->assertJsonPath('errors.class_uuids.0', 'Choose at least one class.')->assertJsonPath('errors.student_uuids.0', 'Choose at least one student.');
        $this->postJson('/api/enrollments', ['student_uuids' => [$ana->uuid], 'class_uuids' => ['019b0000-0000-7000-8000-000000000000']])->assertJsonValidationErrors('class_uuids');

        $this->actingAs(User::factory()->admin('school_admin')->create());
        $enroll([$stranger], [$foreign])->assertForbidden();
        $this->assertSame(0, DB::table('enrollments')->count());
    }

    public function test_finding_students_to_enroll(): void
    {
        $teacher = User::factory()->teacher()->create();
        $ana = User::factory()->student('senior_high', 11)->create(['first_name' => 'Ana', 'last_name' => 'Alba', 'email' => 'ana@enj.example']);
        $ben = User::factory()->student('college', 1)->create(['first_name' => 'Ben', 'last_name' => 'Bato', 'email' => 'ben@enj.example']);
        User::factory()->student()->create(['is_active' => false]);
        User::factory()->student()->inSchool(School::create(['name' => 'Far School', 'code' => 'FAR']))->create();
        $welding = $this->course($teacher, [$ana]);
        $old = $this->term('2025-2026', '2025-06-01', false);
        $this->classOf($welding, $teacher, [$ben], $old);
        Group::create(['name' => 'Grade 11 A', 'school_id' => $ana->student->school_id])->members()->attach($ana);

        $this->actingAs(User::factory()->admin('school_registrar')->create());
        $rows = $this->getJson('/api/enrollment/students')->assertOk()->assertJsonPath('meta.total', 2)->json('data');
        $class = $this->firstClass($welding);
        $this->assertSame([['uuid' => $class->uuid, 'code' => $class->code, 'course' => ['uuid' => $welding->uuid, 'title' => 'Welding', 'code' => $welding->code]]], $rows[0]['classes']);
        $this->assertSame([$ana->student->student_number, 'ENJ', 'Grade 11'], [$rows[0]['student_number'], $rows[0]['school']['code'], $rows[0]['detail']]);
        // Ben only had a class last year.
        $this->assertSame([], $rows[1]['classes']);

        $names = fn (string $query) => $this->getJson("/api/enrollment/students?{$query}")->assertOk()->json('data.*.initials');
        $this->assertSame([['BB'], ['AA'], ['AA', 'BB']], [$names('without=1'), $names("without=1&term={$old->uuid}"), $names('without=0')]);
        $this->assertSame([['AA'], ['BB'], ['BB'], []], [$names('search=ana alb'), $names('search=ben@enj'), $names('search='.str_replace('-', '', $ben->student->student_number)), $names('search=zz')]);
        $this->assertSame([['AA'], ['BB'], ['AA']], [$names('level=senior_high&year_level=11'), $names('year_level=1'), $names('group='.Group::sole()->uuid)]);
        $this->getJson('/api/enrollment/students?level=kinder')->assertJsonValidationErrors('level');
        // Others can't look someone up by their number.
        $this->actingAs($teacher)->getJson("/api/messages/contacts?search={$ana->student->student_number}")->assertJsonCount(0, 'data');
    }

    public function test_the_numbers_on_the_first_page(): void
    {
        $registrar = User::factory()->admin('school_registrar')->create();
        $super = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create();
        User::factory()->student()->create(['is_active' => false]);
        [$ana] = User::factory()->student()->count(3)->create();
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        User::factory()->student()->inSchool($far)->create();

        // Without a term there is nothing to count in it.
        $this->actingAs($registrar)->getJson('/api/admin/summary')->assertOk()
            ->assertExactJson(['data' => ['term' => null, 'schools_count' => 1, 'courses_count' => 0, 'students_count' => 3, 'classes_count' => 0, 'students_without_class' => 0, 'classes_without_teacher' => 0]]);

        $welding = $this->course($teacher, [$ana]);
        $this->classOf($welding, $teacher)->update(['teacher_id' => null]);
        $this->classOf($welding, $teacher, [], $this->term('2025-2026', '2025-06-01'));
        $this->classOf($welding, User::factory()->teacher()->inSchool($far)->create());
        $numbers = ['schools_count' => 1, 'courses_count' => 1, 'students_count' => 3, 'classes_count' => 2, 'students_without_class' => 2, 'classes_without_teacher' => 1];
        $this->getJson('/api/admin/summary')->assertJson(['data' => $numbers])->assertJsonPath('data.term.name', '2026-2027')->assertJsonPath('data.term.starts_on', '2026-06-01');
        $this->actingAs($super)->getJson('/api/admin/summary')->assertJson(['data' => [...$numbers, 'schools_count' => 2, 'students_count' => 4, 'classes_count' => 3, 'students_without_class' => 3]]);
    }
}

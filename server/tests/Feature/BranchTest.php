<?php

namespace Tests\Feature;

use App\Guard\UserGuard;
use App\Models\Course;
use App\Models\Group;
use App\Models\School;
use App\Models\User;
use App\Repository\UserRepository;
use App\Service\SchoolService;
use Database\Factories\UserFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Staff who work at more than one branch. */
class BranchTest extends TestCase
{
    private School $near;

    private School $far;

    private School $third;

    protected function setUp(): void
    {
        parent::setUp();
        $this->near = UserFactory::school();
        $this->far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        $this->third = School::create(['name' => 'Third School', 'code' => 'THIRD']);
    }

    private function office(string $role = 'school_admin'): User
    {
        return User::factory()->admin($role)->inSchools($this->near, $this->far)->create();
    }

    private function student(School $school): User
    {
        return User::factory()->student()->inSchool($school)->create();
    }

    public function test_an_admin_of_two_branches_sees_both_and_nothing_of_a_third(): void
    {
        $teachers = $students = $classes = $groups = [];
        foreach ([$this->near, $this->far, $this->third] as $school) {
            $teachers[] = User::factory()->teacher()->inSchool($school)->create();
            $students[] = $this->student($school);
            $groups[] = Group::create(['name' => "Band {$school->code}", 'school_id' => $school->id]);
            $classes[] = $this->firstClass($this->course(end($teachers), [end($students)], $school->code));
        }
        $uuids = fn (string $address) => collect($this->getJson("/api/{$address}")->assertOk()->json('data.*.uuid'))->sort()->values()->all();
        $both = fn (array $all) => collect($all)->take(2)->pluck('uuid')->sort()->values()->all();

        $this->actingAs($this->office());
        $this->assertSame(['ENJ', 'FAR'], $this->getJson('/api/schools')->assertOk()->json('data.*.code'));
        $this->assertSame($both([$teachers[0], $teachers[1]]), $uuids('users?role=teacher'));
        $this->assertSame($both($students), $uuids('users?role=student'));
        $this->assertSame($both($students), $uuids('enrollment/students'));
        $this->assertSame($both($classes), $uuids('classes'));
        $this->assertSame($both($groups), $uuids('groups'));
        foreach (['classes' => $classes, 'enrollment/students' => $students] as $address => $all) {
            $this->assertSame([$all[1]->uuid], $uuids("{$address}?school={$this->far->uuid}"));
            $this->assertSame([], $uuids("{$address}?school={$this->third->uuid}"));
        }

        $this->getJson('/api/admin/summary')->assertJson(['data' => ['schools_count' => 2, 'students_count' => 2, 'classes_count' => 2]]);
        $this->getJson('/api/admin/kpis')->assertJson(['data' => ['students_count' => 2, 'enrolled_count' => 2]]);
        foreach ([200, 200, 403] as $place => $status) {
            foreach (["users/{$teachers[$place]->uuid}", "users/{$students[$place]->uuid}", "profiles/{$students[$place]->uuid}", "classes/{$classes[$place]->uuid}/students", "groups/{$groups[$place]->uuid}"] as $address) {
                $this->assertSame($status, $this->getJson("/api/{$address}")->status(), $address);
            }
        }
        $this->putJson("/api/classes/{$classes[2]->uuid}", ['teacher_uuid' => null])->assertForbidden();
        $this->deleteJson("/api/courses/{$classes[2]->course->uuid}")->assertStatus(422);
    }

    public function test_with_two_branches_someone_chooses_one(): void
    {
        $this->term();
        $url = '/api/courses/'.Course::create(['code' => 'W', 'title' => 'Welding'])->uuid.'/classes';
        $file = fn () => UploadedFile::fake()->createWithContent('a.csv', "first_name,last_name,email,program\nAna,Cruz,ana@enj.example,tech-voc");
        $import = fn (array $more = []) => $this->post('/api/students/import', ['check' => 0, 'file' => $file(), ...$more], ['Accept' => 'application/json']);
        $student = ['role' => 'student', 'first_name' => 'Ben', 'last_name' => 'Cruz', 'email' => 'ben@enj.example', 'level' => 'tech_voc'];

        $this->actingAs($this->office());
        foreach ([[], ['school_uuid' => $this->third->uuid]] as $wrong) {
            $this->postJson($url, ['year' => 1, ...$wrong])->assertJsonPath('errors.school_uuid.0', 'Choose a school.');
            $this->postJson('/api/groups', ['name' => 'A', ...$wrong])->assertJsonPath('errors.school_uuid.0', 'Choose a school.');
            $this->postJson('/api/users', [...$student, ...$wrong])->assertJsonPath('errors.school_uuid.0', 'Choose a school.');
            $import($wrong)->assertJsonPath('errors.school_uuid.0', 'Choose a school.');
        }

        $farSchool = ['school_uuid' => $this->far->uuid];
        foreach (['ENJ' => $this->near, 'FAR' => $this->far] as $code => $school) {
            $this->postJson($url, ['year' => 1, 'school_uuid' => $school->uuid])->assertCreated()->assertJsonPath('data.school.code', $code)->assertJsonPath('data.code', '1A');
            $this->postJson('/api/groups', ['name' => 'A', 'school_uuid' => $school->uuid])->assertCreated()->assertJsonPath('data.school.code', $code)->assertJsonPath('data.can_edit', true);
        }
        $this->postJson('/api/users', [...$student, ...$farSchool])->assertCreated()->assertJsonPath('data.school.code', 'FAR');
        $import($farSchool)->assertJsonPath('saved', true);
        $this->assertSame([0, 2], [$this->near->students()->count(), $this->far->students()->count()]);
    }

    public function test_a_registrar_enrolls_at_both_branches(): void
    {
        [$ana, $ben, $cy] = array_map($this->student(...), [$this->near, $this->far, $this->third]);
        [$near, $far, $third] = array_map(fn (School $school) => $this->firstClass($this->course(User::factory()->teacher()->inSchool($school)->create(), [], $school->code)), [$this->near, $this->far, $this->third]);
        $enroll = fn (array $students, array $classes) => $this->postJson('/api/enrollments', ['student_uuids' => array_column($students, 'uuid'), 'class_uuids' => array_column($classes, 'uuid')]);

        $this->actingAs($this->office('school_registrar'));
        $enroll([$ana], [$near])->assertOk();
        $enroll([$ben], [$far])->assertOk();
        $enroll([$ana], [$near, $far])->assertJsonValidationErrors('class_uuids');
        $enroll([$ana], [$far])->assertJsonValidationErrors('class_uuids');
        $enroll([$cy], [$third])->assertForbidden();
        $this->postJson("/api/classes/{$far->uuid}/students", ['student_uuids' => [$ana->uuid]])->assertJsonValidationErrors('student_uuids');
        $this->postJson("/api/classes/{$third->uuid}/students", ['student_uuids' => [$cy->uuid]])->assertForbidden();
        $this->getJson('/api/users?role=teacher')->assertJsonCount(0, 'data');
    }

    public function test_a_teacher_of_two_branches_teaches_in_both(): void
    {
        $teacher = User::factory()->teacher()->inSchools($this->near, $this->far)->create();
        $nearOnly = User::factory()->teacher()->create();
        $students = [$this->student($this->near), $this->student($this->far)];
        $this->term();
        $course = Course::create(['code' => 'W', 'title' => 'Welding']);
        $add = fn (School $school) => $this->postJson("/api/courses/{$course->uuid}/classes", ['year' => 1, 'school_uuid' => $school->uuid, 'teacher_uuid' => $teacher->uuid]);

        $this->actingAs(User::factory()->admin()->create());
        $classes = array_map(fn (School $school) => $add($school)->assertCreated()->assertJsonPath('data.teacher.uuid', $teacher->uuid)->json('data.uuid'), [$this->near, $this->far]);
        $add($this->third)->assertJsonPath('errors.teacher_uuid.0', 'Choose a teacher of this school.');
        foreach ($classes as $place => $class) {
            $this->postJson("/api/classes/{$class}/students", ['student_uuids' => [$students[$place]->uuid]])->assertOk();
        }

        $this->actingAs($teacher)->getJson("/api/courses/{$course->uuid}")->assertOk()->assertJsonCount(2, 'data.classes');
        foreach ($classes as $place => $class) {
            $this->getJson("/api/classes/{$class}/students")->assertOk()->assertJsonCount(1, 'data');
            $this->getJson("/api/profiles/{$students[$place]->uuid}")->assertOk()->assertJsonPath('data.can_view_all', true);
        }

        // Each office sees its own class of this teacher.
        foreach ([[$this->near, 0], [$this->far, 1]] as [$school, $place]) {
            $this->actingAs(User::factory()->admin('school_admin')->inSchool($school)->create());
            $this->assertSame([$classes[$place]], $this->getJson('/api/classes')->json('data.*.uuid'));
            $this->getJson("/api/profiles/{$teacher->uuid}")->assertOk()->assertJsonPath('data.can_manage', true)->assertJsonPath('data.schools.*.code', ['ENJ', 'FAR']);
        }

        // A class that moves keeps a teacher who works there too, and loses one who doesn't.
        $this->actingAs($this->office());
        $class = fn (User $of) => $this->postJson('/api/courses/'.Course::create(['code' => fake()->unique()->bothify('M-####'), 'title' => 'Moving'])->uuid.'/classes', ['year' => 1, 'school_uuid' => $this->near->uuid, 'teacher_uuid' => $of->uuid])->assertCreated()->json('data.uuid');
        [$kept, $lost] = [$class($teacher), $class($nearOnly)];
        $this->putJson("/api/classes/{$kept}", ['school_uuid' => $this->far->uuid])->assertOk()->assertJsonPath('data.teacher.uuid', $teacher->uuid);
        $this->putJson("/api/classes/{$lost}", ['school_uuid' => $this->far->uuid, 'teacher_uuid' => $nearOnly->uuid])->assertJsonValidationErrors('teacher_uuid');
        $this->putJson("/api/classes/{$lost}", ['school_uuid' => $this->far->uuid])->assertOk()->assertJsonPath('data.teacher', null);
        $this->putJson("/api/classes/{$kept}", ['school_uuid' => $this->third->uuid])->assertJsonValidationErrors('school_uuid');
    }

    public function test_people_of_shared_branches_know_each_other(): void
    {
        $admin = $this->office();
        $teacher = User::factory()->teacher()->inSchools($this->far, $this->third)->create();
        $colleague = User::factory()->admin('school_registrar')->inSchool($this->far)->create();
        $stranger = User::factory()->admin('school_admin')->inSchool($this->third)->create();
        $student = $this->student($this->far);
        $super = User::factory()->admin()->create();
        $contacts = fn (User $user) => User::contactsOf($user)->pluck('id')->sort()->values()->all();

        $this->assertSame([$teacher->id, $colleague->id, $student->id, $super->id], $contacts($admin));
        $this->assertSame([$admin->id, $colleague->id, $super->id], $contacts($student));
        $this->assertSame([$admin->id, $colleague->id, $stranger->id, $super->id], $contacts($teacher));
    }

    public function test_a_school_admin_only_manages_teachers_of_a_shared_branch(): void
    {
        $admin = $this->office();
        $can = fn (User $person) => UserGuard::canManage($admin, $person);

        $this->assertTrue($can(User::factory()->teacher()->inSchools($this->far, $this->third)->create()));
        $this->assertFalse($can(User::factory()->teacher()->inSchool($this->third)->create()));
        $this->assertFalse($can($admin));
        foreach (['school_registrar', 'school_admin'] as $role) {
            $this->assertFalse($can(User::factory()->admin($role)->create()));
        }
        $this->assertFalse($can(User::factory()->admin()->create()));

        $this->actingAs($admin);
        foreach ([['role' => 'super_admin'], ['school_uuids' => [$this->third->uuid]]] as $data) {
            $this->putJson("/api/users/{$admin->uuid}", $data)->assertForbidden();
        }
        $this->assertSame([true, false, false], [UserGuard::canSeeStaffDetails($admin), UserGuard::canSeeStaffDetails($this->office('school_registrar')), UserGuard::canSeeStaffDetails(User::factory()->teacher()->create())]);
        UserGuard::requireStaff($admin);
        $this->expectException(HttpException::class);
        UserGuard::requireStaff($this->student($this->near));
    }

    public function test_a_branch_of_someone_else_stays_when_a_teacher_is_saved(): void
    {
        $teacher = User::factory()->teacher()->inSchools($this->far, $this->third)->create();
        $link = "/api/users/{$teacher->uuid}";
        $codes = fn () => $teacher->fresh()->personel->schools->pluck('code')->all();

        $this->actingAs($this->office());
        $this->putJson($link, ['school_uuids' => [$this->near->uuid, $this->far->uuid]])->assertOk();
        $this->assertSame(['ENJ', 'FAR', 'THIRD'], $codes());
        $this->putJson($link, ['school_uuids' => [$this->near->uuid]])->assertOk();
        $this->assertSame(['ENJ', 'THIRD'], $codes());
        $this->putJson($link, ['school_uuids' => [$this->near->uuid, $this->third->uuid]])->assertJsonPath('errors.school_uuids.0', 'Choose from your own schools.');
        $this->putJson($link, ['first_name' => 'Ana'])->assertOk();
        $this->assertSame(['ENJ', 'THIRD'], $codes());

        // Not a way into another branch or the office.
        $new = ['role' => 'teacher', 'first_name' => 'Ben', 'last_name' => 'Cruz', 'email' => 'ben@enj.example', 'login_id' => 'ben', 'phone' => '0977 117 1913'];
        $this->postJson('/api/users', [...$new, 'school_uuids' => [$this->third->uuid]])->assertJsonValidationErrors('school_uuids');
        $this->postJson('/api/users', $new)->assertJsonPath('errors.school_uuids.0', 'Choose at least one school.');
        $this->postJson('/api/users', [...$new, 'role' => 'school_admin', 'school_uuids' => [$this->near->uuid]])->assertJsonValidationErrors('role');
        $this->putJson($link, ['role' => 'school_admin'])->assertJsonValidationErrors('role');
        $this->postJson('/api/users', [...$new, 'school_uuids' => [$this->near->uuid, $this->far->uuid]])->assertCreated()->assertJsonPath('data.schools.*.code', ['ENJ', 'FAR']);
    }

    public function test_the_branches_someone_gets(): void
    {
        $service = app(SchoolService::class);
        [$near, $far, $third] = [$this->near, $this->far, $this->third];
        $super = User::factory()->admin()->create();
        $office = $this->office();
        $small = User::factory()->admin('school_admin')->create();
        $teacher = User::factory()->teacher()->inSchools($near, $third)->create();
        $ids = fn (User $by, array $schools, ?User $person = null) => $service->idsFor($by, array_column($schools, 'uuid'), $person);
        $problem = function (User $by, array $schools, ?User $person = null) use ($ids) {
            try {
                $ids($by, $schools, $person);
            } catch (ValidationException $error) {
                return $error->errors()['school_uuids'][0];
            }

            return null;
        };

        $this->assertEqualsCanonicalizing([$near->id, $third->id], $ids($super, [$near, $third]));
        $this->assertSame([$far->id], $ids($super, [$far], $teacher));
        $this->assertSame('Choose at least one school.', $problem($super, []));
        $this->assertSame('Choose schools from the list.', $problem($super, [(object) ['uuid' => '019b0000-0000-7000-8000-000000000000']]));

        $this->assertSame([$near->id], $ids($small, []));
        $this->assertSame('Choose from your own schools.', $problem($small, [$far]));
        $this->assertSame('Choose from your own schools.', $problem($office, [$near, $third]));
        $this->assertSame('Choose at least one school.', $problem($office, []));

        // The third branch isn't theirs, so it stays.
        $this->assertEqualsCanonicalizing([$far->id, $third->id], $ids($office, [$far], $teacher));
        $this->assertSame([$third->id], $ids($office, [], $teacher));
        $this->assertEqualsCanonicalizing([$near->id, $third->id], $ids($small, [], $teacher));
        $this->assertSame('Choose at least one school.', $problem($office, [], User::factory()->teacher()->inSchool($far)->create()));
    }

    public function test_only_a_super_admin_decides_how_a_shared_teacher_logs_in(): void
    {
        [$near, $far] = [$this->near, $this->far];
        $admin = User::factory()->admin('school_admin')->inSchools($near)->create();
        $shared = User::factory()->teacher()->inSchools($near, $far)->create(['login_id' => 'shared']);
        $url = "/api/users/{$shared->uuid}";
        $this->actingAs($admin);

        $this->getJson($url)->assertOk()->assertJsonPath('data.can_change_login', false);
        $this->postJson("{$url}/password-link")->assertForbidden();
        foreach (['email' => 'mine@enj.example', 'login_id' => 'mine', 'is_active' => false] as $field => $value) {
            $this->putJson($url, [$field => $value])->assertJsonValidationErrors($field);
        }
        $this->postJson("{$url}/check", ['step' => 'account', 'email' => 'mine@enj.example'])->assertJsonValidationErrors('email');
        // The rest is fine, and so is sending what they already have.
        $this->putJson($url, ['first_name' => 'Nina', 'email' => $shared->email, 'login_id' => 'shared', 'is_active' => true])->assertOk()->assertJsonPath('data.first_name', 'Nina');

        // Someone who looks after both branches can do it all.
        $this->actingAs(User::factory()->admin('school_admin')->inSchools($near, $far)->create());
        $this->getJson($url)->assertOk()->assertJsonPath('data.can_change_login', true);
        $this->putJson($url, ['email' => 'new@enj.example'])->assertOk();
        $this->postJson("{$url}/password-link")->assertOk();
    }

    public function test_a_branch_that_was_added_in_the_meantime_stays(): void
    {
        [$near, $far] = [$this->near, $this->far];
        $teacher = User::factory()->teacher()->inSchools($near)->create();
        $open = User::find($teacher->id);
        $open->load('personel');
        $teacher->personel->schools()->attach($far->id);

        app(UserRepository::class)->update($open, ['first_name' => 'Nina', 'school_ids' => [$near->id]]);

        $this->assertEqualsCanonicalizing([$near->id, $far->id], $teacher->fresh()->schoolIds());
    }
}

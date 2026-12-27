<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\Group;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** The School Registrar enrolls students and keeps their accounts, and nothing else. */
class RegistrarTest extends TestCase
{
    public function test_registrars_keep_the_accounts_of_students_and_parents(): void
    {
        $registrar = User::factory()->admin('school_registrar')->create();
        $this->postJson('/api/auth/admin/login', ['user_id' => $registrar->login_id, 'password' => 'Password-12345'])->assertOk()->assertJsonPath('data.role', 'school_registrar')->assertJsonPath('data.school.code', 'ENJ');
        $this->actingAs($registrar);
        $person = ['first_name' => 'Ana', 'last_name' => 'Lopez', 'email' => 'ana@enj.example'];

        $ana = $this->postJson('/api/users', [...$person, 'role' => 'student', 'level' => 'tech_voc'])->assertCreated()->assertJsonPath('data.school.code', 'ENJ')->json('data.uuid');
        $parent = $this->postJson('/api/users', [...$person, 'email' => 'may@enj.example', 'role' => 'parent'])->assertCreated()->json('data.uuid');
        $this->putJson("/api/users/{$ana}", ['first_name' => 'Anna'])->assertOk();
        $this->postJson("/api/users/{$ana}/guardians", ['guardian_uuid' => $parent, 'relationship' => 'mother'])->assertNoContent();
        $this->getJson("/api/profiles/{$ana}")->assertOk()->assertJsonPath('data.can_manage', true)->assertJsonPath('data.parents.0.uuid', $parent)->assertJsonPath('data.can_view_photos', false);
        $this->deleteJson("/api/users/{$ana}/guardians/{$parent}")->assertNoContent();
        $group = $this->postJson('/api/groups', ['name' => 'Grade 11 A', 'member_uuids' => [$ana]])->assertCreated()->json('data.uuid');
        $this->putJson("/api/groups/{$group}", ['name' => 'Grade 11 B'])->assertOk();
        $this->getJson('/api/users')->assertJsonCount(2, 'data');
    }

    public function test_registrars_change_nothing_else(): void
    {
        [$teacher, $colleague, $admin] = [User::factory()->teacher()->create(), User::factory()->admin('school_registrar')->create(), User::factory()->admin('school_admin')->create()];
        $ana = User::factory()->student()->create();
        $course = $this->course($teacher, [$ana]);
        $class = $this->firstClass($course);
        $lab = $this->activity($course, ['title' => 'Lab', 'due_at' => now()->addDay()]);
        $sent = $this->actingAs($ana)->postJson("/api/activities/{$lab->uuid}/submissions", ['file' => UploadedFile::fake()->createWithContent('a.txt', 'a')])->json('data');
        $award = Award::create(['title' => 'Best', 'student_id' => $ana->id]);
        $lesson = $course->lessons()->sole();
        $term = $this->term();

        $this->actingAs(User::factory()->admin('school_registrar')->create());
        foreach ([
            ['POST', 'schools'], ['POST', 'terms'], ['PUT', "terms/{$term->uuid}"], ['DELETE', "terms/{$term->uuid}"],
            ['POST', "courses/{$course->uuid}/classes"], ['PUT', "classes/{$class->uuid}"], ['DELETE', "classes/{$class->uuid}"], ['PUT', "classes/{$class->uuid}/activities/{$lab->uuid}"],
            ['POST', 'courses'], ['GET', "courses/{$course->uuid}"], ['PUT', "courses/{$course->uuid}"], ['DELETE', "courses/{$course->uuid}"], ['POST', "courses/{$course->uuid}/lessons"], ['PUT', "lessons/{$lesson->uuid}"], ['DELETE', "lessons/{$lesson->uuid}"],
            ['POST', "courses/{$course->uuid}/activities"], ['GET', "activities/{$lab->uuid}"], ['DELETE', "activities/{$lab->uuid}"],
            ['GET', "activities/{$lab->uuid}/submissions"], ['PATCH', "submissions/{$sent['uuid']}"], ['GET', "files/{$sent['file']['uuid']}/download"],
            ['POST', 'announcements'], ['GET', 'awards'], ['POST', 'awards'], ['DELETE', "awards/{$award->uuid}"], ['POST', 'shared-files'],
            ['POST', "users/{$ana->uuid}/logout"], ['GET', "users/{$teacher->uuid}"], ['PUT', "users/{$teacher->uuid}"], ['PUT', "users/{$colleague->uuid}"], ['PUT', "users/{$admin->uuid}"],
        ] as [$method, $address]) {
            $this->assertSame(403, $this->json($method, "/api/{$address}")->status(), "{$method} {$address}");
        }
        foreach (['teacher', 'school_registrar', 'school_admin', 'super_admin'] as $role) {
            $this->postJson('/api/users', ['role' => $role])->assertJsonValidationErrors('role');
        }
        $this->getJson('/api/users?role=teacher')->assertJsonCount(0, 'data');
        // They do see the terms and classes to enroll in.
        $this->getJson('/api/terms')->assertJsonCount(1, 'data');
        $this->getJson('/api/classes')->assertJsonCount(1, 'data')->assertJsonPath('data.0.teacher.uuid', $teacher->uuid);
        $this->getJson("/api/classes/{$class->uuid}/students")->assertJsonCount(1, 'data');
    }

    public function test_the_admin_area_is_closed_for_everyone_else(): void
    {
        [$teacher, $ana, $parent] = [User::factory()->teacher()->create(), User::factory()->student()->create(), User::factory()->create()];
        $class = $this->firstClass($this->course($teacher, [$ana]));
        $group = Group::create(['name' => 'A', 'school_id' => $ana->student->school_id]);

        foreach ([$teacher, $ana, $parent] as $person) {
            $this->actingAs($person);
            foreach ([
                ['GET', 'admin/summary'], ['GET', 'schools'], ['POST', 'schools'], ['GET', 'terms'], ['POST', 'terms'], ['PUT', "terms/{$this->term()->uuid}"], ['DELETE', "terms/{$this->term()->uuid}"],
                ['GET', 'classes'], ['PUT', "classes/{$class->uuid}"], ['DELETE', "classes/{$class->uuid}"], ['POST', "classes/{$class->uuid}/students"], ['DELETE', "classes/{$class->uuid}/students/{$ana->uuid}"],
                ['GET', 'enrollment/students'], ['POST', 'enrollments'], ['POST', 'students/import'],
                ['GET', 'users'], ['POST', 'users'], ['PUT', "users/{$ana->uuid}"], ['POST', "users/{$ana->uuid}/guardians"], ['POST', "users/{$ana->uuid}/logout"],
                ['POST', 'groups'], ['PUT', "groups/{$group->uuid}"],
            ] as [$method, $address]) {
                $this->assertSame(403, $this->json($method, "/api/{$address}")->status(), "{$person->role->value}: {$method} {$address}");
            }
        }
    }
}

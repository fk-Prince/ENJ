<?php

namespace Tests\Feature;

use App\Models\Photo;
use App\Models\User;
use Tests\TestCase;

/** What school admins may do, and what only super admins may do. */
class RoleTest extends TestCase
{
    private const PERSON = ['first_name' => 'Ana', 'last_name' => 'Cruz', 'email' => 'ana@enj.example'];

    public function test_school_admins_run_the_school(): void
    {
        $office = User::factory()->admin('school_admin')->create();
        $student = User::factory()->student()->create();
        $this->postJson('/api/auth/admin/login', ['user_id' => $office->login_id, 'password' => 'Password-12345'])->assertOk()->assertJsonPath('data.role', 'school_admin')->assertJsonPath('data.detail', 'Local School Administrator');

        $this->term();
        $this->actingAs($office);
        $teacher = $this->postJson('/api/users', [...self::PERSON, 'role' => 'teacher', 'login_id' => 'ana', 'phone' => '0977 117 1913'])->assertCreated()->json('data.uuid');
        $this->putJson("/api/users/{$teacher}", ['first_name' => 'Anna'])->assertOk();
        $this->putJson("/api/users/{$student->uuid}", ['is_active' => false])->assertOk();
        $this->postJson("/api/users/{$student->uuid}/logout")->assertNoContent();
        $course = $this->postJson('/api/courses', ['title' => 'Cooking', 'code' => 'COOK', 'programs' => [$this->program()->uuid]])->assertCreated()->json('data.uuid');
        $module = $this->postJson("/api/courses/{$course}/lessons", ['title' => 'One'])->assertCreated()->json('data.uuid');
        $class = $this->postJson("/api/courses/{$course}/classes", ['year' => 1, 'teacher_uuid' => $teacher])->assertCreated()->json('data.uuid');
        $this->postJson("/api/classes/{$class}/students", ['student_uuids' => [$student->uuid]])->assertOk();
        $this->postJson("/api/courses/{$course}/activities", ['class_uuid' => $class, 'type' => 'text', 'title' => 'Read', 'instructions' => 'Text', 'lesson_uuid' => $module])->assertCreated();
        $this->getJson("/api/courses/{$course}")->assertOk();
        $this->postJson('/api/announcements', ['title' => 'Hello', 'body' => 'Everyone'])->assertCreated();
        $this->postJson('/api/groups', ['name' => 'Group'])->assertCreated();
        $this->getJson('/api/awards')->assertOk();
    }

    public function test_only_super_admins_touch_accounts_of_admins(): void
    {
        [$office, $colleague] = User::factory()->admin('school_admin')->count(2)->create();
        $super = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create();
        $login = ['login_id' => 'boss', 'phone' => '0977 117 1913'];

        $this->actingAs($office);
        foreach (['school_admin', 'super_admin'] as $role) {
            $this->postJson('/api/users', [...self::PERSON, ...$login, 'role' => $role])->assertJsonValidationErrors('role');
            $this->putJson("/api/users/{$teacher->uuid}", [...$login, 'role' => $role])->assertJsonValidationErrors('role');
        }
        foreach ([$super, $colleague, $office] as $admin) {
            $this->putJson("/api/users/{$admin->uuid}", ['password' => 'Taken-over-12345'])->assertForbidden();
            $this->postJson("/api/users/{$admin->uuid}/logout")->assertForbidden();
        }
        // The photo of a student can be taken down, the one of a super admin can't.
        $photoOf = fn (User $owner) => Photo::forceCreate(['user_id' => $owner->id, 'path' => 'photos/x.webp'])->uuid;
        $this->deleteJson('/api/photos/'.$photoOf(User::factory()->student()->create()))->assertSuccessful();
        $this->deleteJson('/api/photos/'.$photoOf($super))->assertNotFound();
        // Everyone changes their own photo and text on the profile page.
        $this->putJson('/api/profile', ['about' => 'Front office'])->assertOk();

        $this->actingAs($super);
        $made = $this->postJson('/api/users', [...self::PERSON, ...$login, 'role' => 'school_admin'])->assertCreated()->json('data.uuid');
        $this->putJson("/api/users/{$made}", ['role' => 'super_admin'])->assertOk()->assertJsonPath('data.detail', 'Administrator');
        $this->putJson("/api/users/{$office->uuid}", ['role' => 'teacher'])->assertOk();
        $this->postJson("/api/users/{$colleague->uuid}/logout")->assertNoContent();
        $this->getJson('/api/users?role=school_admin')->assertJsonCount(1, 'data');
    }
}

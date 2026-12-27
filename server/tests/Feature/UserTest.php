<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserTest extends TestCase
{
    private const STUDENT = ['role' => 'student', 'first_name' => 'Ana', 'last_name' => 'Lopez', 'email' => 'Ana@enj.example', 'level' => 'senior_high', 'year_level' => 12];

    public function test_only_admins_manage_accounts(): void
    {
        $this->getJson('/api/users')->assertUnauthorized();

        foreach ([User::factory()->student()->create(), User::factory()->teacher()->create(), User::factory()->create()] as $user) {
            $this->actingAs($user)->getJson('/api/users')->assertForbidden();
            $this->actingAs($user)->postJson('/api/users', self::STUDENT)->assertForbidden();
        }
    }

    public function test_each_kind_of_user_gets_the_right_rows(): void
    {
        $this->actingAs(User::factory()->admin()->create(['first_name' => 'Dina', 'last_name' => 'Reyes', 'email' => 'dina@enj.example']));
        // There is one school, so nobody has to choose it.
        UserFactory::school();

        $student = $this->postJson('/api/users', self::STUDENT)->assertCreated()->assertJsonPath('data.detail', 'Grade 12')->assertJsonPath('data.email', 'ana@enj.example')->json('data.uuid');
        $number = User::firstWhere('email', 'ana@enj.example')->student->student_number;
        $this->assertSame(sprintf('ST-%03d-000001', UserFactory::school()->id), $number);
        // Nobody chooses or changes it.
        $this->putJson("/api/users/{$student}", ['student_number' => 'S-1'])->assertOk()->assertJsonPath('data.student_number', $number);

        $teacher = ['role' => 'teacher', 'first_name' => 'Ben', 'last_name' => 'Tan', 'email' => 'ben@enj.example', 'login_id' => 'ben', 'phone' => '0977 117 1913'];
        $this->postJson('/api/users', $teacher)->assertCreated()->assertJsonPath('data.role', 'teacher')
            ->assertJsonPath('data.employee_number', fn (string $given) => $given === sprintf('EMP-%03d-000001', User::firstWhere('email', 'ben@enj.example')->id));
        $this->assertDatabaseHas('personels', ['role' => 'teacher']);

        $parent = $this->postJson('/api/users', ['role' => 'parent', 'first_name' => 'Cy', 'last_name' => 'Lopez', 'email' => 'cy@enj.example'])->assertCreated()->assertJsonPath('data.role', 'parent')->json('data.uuid');
        $this->postJson("/api/users/{$student}/guardians", ['guardian_uuid' => $parent, 'relationship' => 'father'])->assertNoContent();
        $this->postJson("/api/users/{$student}/guardians", ['guardian_uuid' => $student, 'relationship' => 'father'])->assertStatus(422);

        $this->getJson('/api/users?role=student')->assertJsonCount(1, 'data');
        $this->getJson('/api/users?search=ana lop')->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $student);
        $this->getJson('/api/users?search=%25')->assertJsonCount(0, 'data');
    }

    public function test_the_personels_table_uses_teacher_by_default(): void
    {
        $user = User::factory()->create();
        DB::table('personels')->insert(['user_id' => $user->id, 'employee_number' => 'E-9']);

        $this->assertSame('teacher', $user->fresh()->role->value);
    }

    public function test_wrong_accounts_are_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        User::factory()->create(['email' => 'ana@enj.example']);

        $this->postJson('/api/users', self::STUDENT)->assertJsonValidationErrors('email');
        $this->postJson('/api/users', [...self::STUDENT, 'email' => 'a@enj.example', 'year_level' => 3])->assertJsonValidationErrors('year_level');
        $this->postJson('/api/users', [...self::STUDENT, 'email' => 'a@enj.example', 'login_id' => 'ana', 'password' => 'Password-12345'])->assertJsonValidationErrors(['login_id', 'password']);
        $this->postJson('/api/users', ['role' => 'super_admin', 'first_name' => 'D', 'last_name' => 'E', 'email' => 'd@enj.example'])->assertJsonValidationErrors(['login_id', 'phone'])->assertJsonMissingValidationErrors(['birth_date', 'school_uuids']);
        $teacher = ['role' => 'teacher', 'first_name' => 'D', 'last_name' => 'E', 'email' => 'd@enj.example', 'login_id' => 'd'];
        $this->postJson('/api/users', [...$teacher, 'login_id' => ''])->assertJsonPath('errors.login_id.0', 'Enter the User ID.')->assertJsonPath('errors.phone.0', 'Enter the phone number.');
        foreach (['1890-01-01' => 'Check the year.', now()->addDay()->toDateString() => 'Enter a day in the past.', '4 May' => 'Enter a full date.'] as $day => $problem) {
            $this->postJson('/api/users', [...$teacher, 'birth_date' => $day])->assertJsonPath('errors.birth_date.0', $problem);
        }
        $this->postJson('/api/users', [...self::STUDENT, 'email' => 'a@enj.example', 'birth_date' => '1990-05-04'])->assertJsonValidationErrors('birth_date');
    }

    public function test_changing_accounts(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student('senior_high', 11)->create();
        $teacher = User::factory()->teacher()->create();
        $this->actingAs($admin);

        $this->putJson("/api/users/{$student->uuid}", ['year_level' => 12])->assertOk()->assertJsonPath('data.year_level', 12);
        $this->putJson("/api/users/{$student->uuid}", ['level' => 'tech_voc'])->assertOk()->assertJsonPath('data.year_level', null);
        $this->putJson("/api/users/{$student->uuid}", ['role' => 'super_admin'])->assertJsonValidationErrors('role');
        $this->putJson("/api/users/{$teacher->uuid}", ['role' => 'super_admin', 'login_id' => 'boss'])->assertOk()->assertJsonPath('data.role', 'super_admin');

        $this->putJson("/api/users/{$admin->uuid}", ['is_active' => false])->assertStatus(422);
        $this->putJson("/api/users/{$admin->uuid}", ['role' => 'teacher'])->assertStatus(422);
        $this->putJson("/api/users/{$admin->uuid}", ['role' => 'school_admin'])->assertStatus(422);
        $this->putJson("/api/users/{$admin->uuid}", ['first_name' => 'New'])->assertOk()->assertJsonPath('data.first_name', 'New');
        $this->getJson('/api/users/not-a-uuid')->assertNotFound()->assertExactJson(['message' => 'Not found.']);
    }
}

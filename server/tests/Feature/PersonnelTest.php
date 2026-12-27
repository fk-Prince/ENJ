<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/** Accounts of everyone who works at ENJ. */
class PersonnelTest extends TestCase
{
    private const PERSON = ['first_name' => 'Tina', 'last_name' => 'Lopez', 'email' => 'tina@enj.example', 'login_id' => 'tina', 'phone' => '0977 117 1913'];

    private const HOME = ['province' => 'Davao del Sur', 'city' => 'Davao City', 'barangay' => 'Buhangin', 'street' => '12 Rizal Street', 'zip_code' => '8000'];

    private const AWAY = ['province' => 'Metro Manila', 'city' => 'Manila', 'barangay' => 'Barangay 1', 'street' => null, 'zip_code' => null];

    private const DETAILS = [
        'middle_name' => 'Cruz', 'suffix' => 'Jr.', 'birth_date' => '1990-05-04', 'current_address' => self::HOME, 'permanent_address' => self::AWAY, 'emergency_name' => 'Ben Lopez',
        'emergency_relationship' => 'Brother', 'emergency_phone' => '0917 123 4567', 'hired_on' => '2020-06-01',
    ];

    private const TEACHING = [
        'employment_type' => 'part_time', 'education' => 'master', 'specialization' => 'Welding',
        'certificates' => [['type' => 'NTTC', 'title' => 'Welding NC II', 'number' => 'N-1', 'expires_on' => '2030-01-31'], ['type' => 'NC', 'title' => 'Cookery', 'number' => 'C-2', 'expires_on' => null]],
    ];

    private const CLEANED = ['phone' => '+639771171913', 'emergency_phone' => '+639171234567'];

    private function branch(string $code): School
    {
        return School::create(['name' => "{$code} Branch", 'code' => $code]);
    }

    private function teacher(array $more = []): array
    {
        return [...self::PERSON, 'role' => 'teacher', ...$more];
    }

    public function test_a_teacher_is_saved_with_every_field(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        [$near, $far] = [$this->branch('NEAR'), $this->branch('FAR')];
        [$welding, $cooking] = [$this->program('WELD'), $this->program('COOK')];
        $data = $this->teacher([...self::DETAILS, ...self::TEACHING, 'school_uuids' => [$near->uuid, $far->uuid], 'program_uuids' => [$welding->uuid, $cooking->uuid]]);

        $answer = $this->postJson('/api/users', $data)->assertCreated()->assertJsonPath('data.has_password', false)->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.must_change_password')
            ->assertJsonStructure(['password_link' => ['url', 'expires_at', 'emailed']]);
        $uuid = $answer->json('data.uuid');
        $expected = [...self::PERSON, ...self::DETAILS, ...self::TEACHING, ...self::CLEANED, 'role' => 'teacher', 'position' => null, 'documents' => []];
        foreach ([$answer, $this->getJson("/api/users/{$uuid}")->assertOk()] as $response) {
            foreach ($expected as $field => $value) {
                $this->assertEquals($value, $response->json("data.{$field}"), $field);
            }
            // By name, and the first one is the school.
            $this->assertSame([$far->uuid, $near->uuid], $response->json('data.schools.*.uuid'));
            $this->assertSame($far->uuid, $response->json('data.school.uuid'));
            $this->assertSame([$cooking->uuid, $welding->uuid], $response->json('data.programs.*.uuid'));
        }

        // What isn't sent stays.
        $this->putJson("/api/users/{$uuid}", ['first_name' => 'Nina'])->assertOk()->assertJsonPath('data.first_name', 'Nina');
        $this->putJson("/api/users/{$uuid}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.phone', '+639771171913')->assertJsonPath('data.hired_on', '2020-06-01')->assertJsonCount(2, 'data.schools')->assertJsonCount(2, 'data.programs')->assertJsonCount(2, 'data.certificates');

        // Everything optional can be emptied.
        $empty = array_fill_keys([...array_keys(self::DETAILS), ...array_keys(self::TEACHING), 'program_uuids'], null);
        $response = $this->putJson("/api/users/{$uuid}", [...$empty, 'school_uuids' => [$near->uuid]])->assertOk()->assertJsonPath('data.schools.*.uuid', [$near->uuid])->assertJsonPath('data.programs', [])->assertJsonPath('data.certificates', []);
        foreach (array_keys([...self::DETAILS, 'education' => 0, 'employment_type' => 0, 'specialization' => 0]) as $field) {
            $this->assertNull($response->json("data.{$field}"), $field);
        }
        $this->putJson("/api/users/{$uuid}", ['phone' => null])->assertJsonPath('errors.phone.0', 'Enter the phone number.');
    }

    public function test_the_office_is_saved_with_every_field(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $near = $this->branch('NEAR');

        foreach (['school_registrar', 'school_admin', 'super_admin'] as $role) {
            $schools = $role === 'super_admin' ? [] : [$near->uuid];
            $person = [...self::PERSON, 'email' => "{$role}@enj.example", 'login_id' => $role];
            $uuid = $this->postJson('/api/users', [...$person, ...self::DETAILS, 'role' => $role, 'position' => 'Head of office', ...($schools ? ['school_uuids' => $schools] : [])])->assertCreated()->json('data.uuid');
            $response = $this->getJson("/api/users/{$uuid}")->assertOk()->assertJsonPath('data.schools.*.uuid', $schools)->assertJsonPath('data.school.uuid', $schools[0] ?? null);
            foreach ([...$person, ...self::DETAILS, ...self::CLEANED, 'role' => $role, 'position' => 'Head of office'] as $field => $value) {
                $this->assertEquals($value, $response->json("data.{$field}"), $field);
            }
        }
        $this->postJson('/api/users', [...self::PERSON, 'role' => 'super_admin', 'school_uuids' => [$near->uuid]])->assertJsonValidationErrors('school_uuids');
    }

    public function test_fields_of_another_role_are_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $school = UserFactory::school();
        $refused = "This doesn't belong to this kind of account.";

        $errors = $this->postJson('/api/users', [...self::PERSON, ...self::TEACHING, 'role' => 'school_registrar', 'program_uuids' => [$this->program()->uuid]])->assertStatus(422)->json('errors');
        $this->assertEquals(array_fill_keys(['employment_type', 'education', 'specialization', 'certificates', 'program_uuids'], [$refused]), $errors);
        $this->postJson('/api/users', $this->teacher(['position' => 'Boss', 'school_uuid' => $school->uuid]))->assertJsonPath('errors', ['school_uuid' => [$refused], 'position' => [$refused]]);
        $student = ['role' => 'student', 'first_name' => 'Sam', 'last_name' => 'Lopez', 'email' => 'sam@enj.example', 'level' => 'tech_voc'];
        $this->postJson('/api/users', [...$student, 'phone' => '0977 117 1913', 'school_uuids' => [$school->uuid], 'hired_on' => '2020-06-01'])->assertJsonValidationErrors(['phone', 'school_uuids', 'hired_on']);
        // Empty ones do no harm.
        $this->postJson('/api/users', [...$student, 'phone' => null, 'certificates' => []])->assertCreated()->assertJsonMissingPath('password_link')->assertJsonMissingPath('data.has_password');
        $this->postJson('/api/users', ['role' => 'parent', 'first_name' => 'Cy', 'last_name' => 'Lopez', 'email' => 'cy@enj.example'])->assertCreated()->assertJsonMissingPath('password_link');
        // Without a role, that is the only problem.
        $this->postJson('/api/users', [...self::PERSON, ...self::TEACHING])->assertJsonPath('errors', ['role' => ['Choose the account type.']]);
        $this->postJson('/api/users', [...self::PERSON, 'role' => ['teacher']])->assertJsonValidationErrors('role');
    }

    public function test_wrong_values_are_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        UserFactory::school();
        $problem = fn (array $fields, string $field, string $message) => $this->assertSame([$message], $this->postJson('/api/users', $this->teacher($fields))->assertStatus(422)->json('errors')[$field] ?? null, $field);

        $problem(['phone' => '123'], 'phone', "This phone number isn't right. Check the country and the digits.");
        $problem(['hired_on' => '1949-01-01'], 'hired_on', 'Check the year.');
        $problem(['hired_on' => now()->addYear()->addDay()->toDateString()], 'hired_on', 'Choose a day at most one year from now.');
        $problem(['education' => 'none'], 'education', 'Choose one from the list.');
        $problem(['employment_type' => 'none'], 'employment_type', 'Choose one from the list.');
        $problem(['emergency_name' => 'Ben', 'emergency_phone' => null], 'emergency_phone', 'Enter the phone number of the emergency contact.');
        $problem(['emergency_name' => 'Ben'], 'emergency_phone', 'Enter the phone number of the emergency contact.');
        $problem(['emergency_phone' => '0917 123 4567'], 'emergency_name', 'Enter the name of the emergency contact.');

        $good = self::TEACHING['certificates'][0];
        $wrong = ['type' => 'PRC', 'title' => '', 'number' => str_repeat('1', 51), 'expires_on' => 'soon'];
        $this->assertEquals([
            'certificates.1.type' => ['Choose NTTC or NC.'],
            'certificates.1.title' => ['Enter the qualification, like Cookery NC II.'],
            'certificates.1.number' => ['Use at most 50 characters.'],
            'certificates.1.expires_on' => ['Enter a full date.'],
            'certificates.2.title' => ['Use at most 100 characters.'],
        ], $this->postJson('/api/users', $this->teacher(['certificates' => [$good, $wrong, [...$good, 'title' => str_repeat('a', 101)]]]))->assertStatus(422)->json('errors'));
        $problem(['certificates' => array_fill(0, 21, $good)], 'certificates', 'Add up to 20 certificates.');
        $this->postJson('/api/users', $this->teacher(['certificates' => ['text']]))->assertJsonValidationErrors('certificates.0.type');
        foreach (['certificates', 'program_uuids', 'school_uuids'] as $list) {
            $this->postJson('/api/users', $this->teacher([$list => 'text']))->assertJsonValidationErrors($list);
        }
        $this->postJson('/api/users', $this->teacher(['school_uuids' => [['x']]]))->assertJsonValidationErrors('school_uuids.0');
        $this->assertDatabaseMissing('users', ['email' => 'tina@enj.example']);
        // Nothing but the fields of the form is saved.
        $uuid = $this->postJson('/api/users', $this->teacher(['certificates' => [[...$good, 'extra' => 'x']], 'employee_number' => 'E-1', 'must_change_password' => true, 'microsoft_id' => 'x']))->assertCreated()->json('data.uuid');
        $person = User::firstWhere('uuid', $uuid);
        $this->assertEqualsCanonicalizing(array_keys($good), array_keys($person->personel->certificates[0]));
        $this->assertNotSame('E-1', $person->personel->employee_number);
        $this->assertSame([false, null], [$person->must_change_password, $person->microsoft_id]);
    }

    public function test_only_active_programs_can_be_added_but_old_ones_stay(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        UserFactory::school();
        [$welding, $old] = [$this->program('WELD'), $this->program('OLD', false)];
        $gone = 'This program is inactive or gone. Choose another one.';

        $this->postJson('/api/users', $this->teacher(['program_uuids' => [$welding->uuid, $old->uuid]]))->assertJsonPath('errors', ['program_uuids.1' => [$gone]]);
        $uuid = $this->postJson('/api/users', $this->teacher(['program_uuids' => [$welding->uuid]]))->assertCreated()->json('data.uuid');
        $welding->update(['is_active' => false]);
        $this->putJson("/api/users/{$uuid}", ['program_uuids' => [$welding->uuid]])->assertOk()->assertJsonCount(1, 'data.programs');
        $this->putJson("/api/users/{$uuid}", ['program_uuids' => [$welding->uuid, $old->uuid]])->assertJsonPath('errors', ['program_uuids.1' => [$gone]]);
        $this->putJson("/api/users/{$uuid}", ['program_uuids' => []])->assertOk()->assertJsonPath('data.programs', []);
        $this->putJson("/api/users/{$uuid}", ['program_uuids' => [$welding->uuid]])->assertJsonPath('errors', ['program_uuids.0' => [$gone]]);
    }

    public function test_every_step_is_checked_by_itself(): void
    {
        $super = User::factory()->admin()->create();
        [$near, $far] = [$this->branch('NEAR'), $this->branch('FAR')];
        $this->actingAs($super);
        $check = fn (string $step, array $fields = [], string $role = 'teacher') => $this->postJson('/api/users/check', ['step' => $step, 'role' => $role, ...$fields]);

        $this->postJson('/api/users/check', [])->assertJsonValidationErrors('step');
        $this->postJson('/api/users/check', ['step' => ['account']])->assertJsonValidationErrors('step');
        $this->assertSame(['first_name', 'last_name', 'email', 'login_id', 'school_uuids'], array_keys($check('account')->assertStatus(422)->json('errors')));
        $this->postJson('/api/users/check', ['step' => 'account'])->assertJsonPath('errors.role.0', 'Choose the account type.');
        $check('account', ['first_name' => 'Tina', 'last_name' => 'Lopez', 'email' => $super->email, 'login_id' => $super->login_id, 'school_uuids' => [$near->uuid]])->assertJsonPath('errors', [
            'email' => ['This email address is already used.'], 'login_id' => ['This User ID is already used.'],
        ]);
        $check('account', self::PERSON)->assertJsonPath('errors', ['school_uuids' => ['Choose at least one school.']]);
        $check('account', [...self::PERSON, 'school_uuids' => [fake()->uuid()]])->assertJsonPath('errors', ['school_uuids' => ['Choose schools from the list.']]);
        $check('account', [...self::PERSON, 'school_uuids' => [$near->uuid, $far->uuid]])->assertNoContent();
        foreach (['school_registrar', 'school_admin'] as $role) {
            $check('account', self::PERSON, $role)->assertJsonValidationErrors('school_uuids');
            $check('account', [...self::PERSON, 'school_uuids' => [$far->uuid]], $role)->assertNoContent();
        }
        $check('account', self::PERSON, 'super_admin')->assertNoContent();

        $this->assertSame(['phone'], array_keys($check('contact')->assertStatus(422)->json('errors')));
        $this->assertSame(['emergency_name'], array_keys($check('contact', ['phone' => '0977 117 1913', 'emergency_phone' => '0917 123 4567'])->assertStatus(422)->json('errors')));
        $check('contact', [...self::DETAILS, 'phone' => '0977 117 1913'])->assertNoContent();

        $check('work', ['hired_on' => 'soon', 'position' => 'Boss'])->assertJsonValidationErrors(['hired_on', 'position']);
        $check('work', ['program_uuids' => [$this->program('OLD', false)->uuid]])->assertJsonValidationErrors('program_uuids.0');
        $check('work', ['employment_type' => 'full_time'])->assertNoContent();
        $check('work', ['position' => 'Boss'], 'super_admin')->assertNoContent();

        $check('qualifications')->assertNoContent();
        $check('qualifications', ['certificates' => [['type' => 'NC']], 'documents' => [['title' => '']]])->assertJsonValidationErrors(['certificates.0.title', 'certificates.0.number', 'documents.0.title']);
        $check('qualifications', ['education' => 'master'], 'school_admin')->assertJsonValidationErrors('education');
        $check('qualifications', ['education' => 'master', 'certificates' => self::TEACHING['certificates']])->assertNoContent();
        $this->assertSame(1, User::count());
    }

    public function test_a_step_is_checked_for_someone_who_is_already_there(): void
    {
        [$near, $far] = [$this->branch('NEAR'), $this->branch('FAR')];
        $teacher = User::factory()->teacher()->inSchools($near, $far)->create(['login_id' => 'tina']);
        $this->course($teacher);
        $home = $teacher->taughtClasses()->first()->school_id;
        [$teaches, $other] = $home === $near->id ? [$near, $far] : [$far, $near];
        $this->actingAs(User::factory()->admin()->create());
        $link = "/api/users/{$teacher->uuid}/check";

        $this->postJson($link, ['step' => 'account', 'email' => $teacher->email, 'login_id' => 'tina'])->assertNoContent();
        $this->postJson($link, ['step' => 'work'])->assertNoContent();
        $this->postJson($link, ['step' => 'account', 'school_uuids' => [$teaches->uuid]])->assertNoContent();
        $message = "This person still has classes this term at {$teaches->name}. Take them out of those classes first.";
        $this->postJson($link, ['step' => 'account', 'school_uuids' => [$other->uuid]])->assertJsonPath('errors', ['school_uuids' => [$message]]);
        $this->putJson("/api/users/{$teacher->uuid}", ['school_uuids' => [$other->uuid]])->assertJsonPath('errors', ['school_uuids' => [$message]]);
        $this->putJson("/api/users/{$teacher->uuid}", ['role' => 'super_admin'])->assertJsonPath('errors', ['school_uuids' => [$message]]);
        $this->term()->update(['is_open' => false]);
        $this->putJson("/api/users/{$teacher->uuid}", ['school_uuids' => [$other->uuid]])->assertOk()->assertJsonPath('data.schools.*.uuid', [$other->uuid]);

        $this->actingAs(User::factory()->admin('school_admin')->create())->postJson($link, ['step' => 'account'])->assertForbidden();
    }

    public function test_a_school_admin_with_one_branch_adds_teachers_there(): void
    {
        [$near, $far] = [$this->branch('NEAR'), $this->branch('FAR')];
        $this->actingAs(User::factory()->admin('school_admin')->inSchool($near)->create());

        foreach (['school_registrar', 'school_admin', 'super_admin'] as $role) {
            $this->postJson('/api/users', [...self::PERSON, 'role' => $role])->assertJsonValidationErrors('role');
            $this->postJson('/api/users/check', ['step' => 'account', ...self::PERSON, 'role' => $role])->assertJsonValidationErrors('role');
            $this->postJson('/api/users/check', ['step' => 'work', 'role' => $role])->assertJsonValidationErrors('role');
        }
        $this->postJson('/api/users', $this->teacher(['school_uuids' => [$far->uuid]]))->assertJsonValidationErrors('school_uuids');
        $uuid = $this->postJson('/api/users', $this->teacher(['school_id' => $far->id, 'school_ids' => [$far->id]]))->assertCreated()->assertJsonPath('data.schools.*.uuid', [$near->uuid])->json('data.uuid');

        $this->putJson("/api/users/{$uuid}", ['role' => 'school_admin'])->assertJsonValidationErrors('role');
        $this->putJson("/api/users/{$uuid}", ['school_uuids' => [$near->uuid, $far->uuid]])->assertJsonValidationErrors('school_uuids');
        $this->putJson("/api/users/{$uuid}", ['role' => 'teacher', 'specialization' => 'Welding'])->assertOk()->assertJsonPath('data.specialization', 'Welding');
        $this->getJson('/api/users?staff=1')->assertOk()->assertJsonPath('data.*.uuid', [$uuid]);
    }

    public function test_a_school_admin_with_two_branches_chooses(): void
    {
        [$near, $far, $other] = [$this->branch('NEAR'), $this->branch('FAR'), $this->branch('OTHER')];
        $this->actingAs(User::factory()->admin('school_admin')->inSchools($near, $far)->create());

        $this->postJson('/api/users', $this->teacher())->assertJsonPath('errors', ['school_uuids' => ['Choose at least one school.']]);
        $this->postJson('/api/users', $this->teacher(['school_uuids' => [$near->uuid, $other->uuid]]))->assertJsonValidationErrors('school_uuids');
        $uuid = $this->postJson('/api/users', $this->teacher(['school_uuids' => [$near->uuid, $far->uuid]]))->assertCreated()->assertJsonCount(2, 'data.schools')->json('data.uuid');
        $this->putJson("/api/users/{$uuid}", ['school_uuids' => [$far->uuid]])->assertOk()->assertJsonPath('data.schools.*.uuid', [$far->uuid]);

        foreach ([User::factory()->teacher(), User::factory()->admin('school_registrar')] as $other) {
            $this->actingAs($other->inSchool($far)->create())->getJson("/api/users/{$uuid}")->assertForbidden();
            $this->putJson("/api/users/{$uuid}", ['first_name' => 'X'])->assertForbidden();
        }
        $this->postJson('/api/users', $this->teacher(['email' => 'new@enj.example', 'login_id' => 'new', 'school_uuids' => [$far->uuid]]))->assertJsonValidationErrors('role');
    }

    public function test_a_shared_teacher_keeps_the_branch_of_someone_else(): void
    {
        [$near, $second, $far] = [$this->branch('NEAR'), $this->branch('SECOND'), $this->branch('FAR')];
        $teacher = User::factory()->teacher()->inSchools($near, $far)->create();
        $ids = fn () => $teacher->personel->schools()->pluck('schools.id')->sort()->values()->all();
        $this->actingAs(User::factory()->admin('school_admin')->inSchools($near, $second)->create());

        $this->putJson("/api/users/{$teacher->uuid}", ['school_uuids' => [$second->uuid]])->assertOk();
        $this->assertSame([$second->id, $far->id], $ids());
        $this->putJson("/api/users/{$teacher->uuid}", ['school_uuids' => [$near->uuid, $second->uuid]])->assertOk();
        $this->assertSame([$near->id, $second->id, $far->id], $ids());
    }

    public function test_a_new_role_empties_what_no_longer_fits(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $near = $this->branch('NEAR');
        $uuid = $this->postJson('/api/users', $this->teacher([...self::DETAILS, ...self::TEACHING, 'school_uuids' => [$near->uuid], 'program_uuids' => [$this->program()->uuid]]))->assertCreated()->json('data.uuid');

        $this->putJson("/api/users/{$uuid}", ['role' => 'school_registrar', 'education' => 'master'])->assertJsonValidationErrors('education');
        $this->putJson("/api/users/{$uuid}", ['role' => 'school_registrar', 'position' => 'Registrar'])->assertOk()
            ->assertJsonPath('data.position', 'Registrar')->assertJsonPath('data.programs', [])->assertJsonPath('data.certificates', [])
            ->assertJsonPath('data.education', null)->assertJsonPath('data.employment_type', null)->assertJsonPath('data.specialization', null)
            ->assertJsonPath('data.hired_on', '2020-06-01')->assertJsonPath('data.schools.*.uuid', [$near->uuid]);
        $this->putJson("/api/users/{$uuid}", ['role' => 'super_admin'])->assertOk()->assertJsonPath('data.position', 'Registrar')->assertJsonPath('data.schools', []);

        // A super admin has no branch, so now one has to be chosen.
        $this->branch('FAR');
        $this->putJson("/api/users/{$uuid}", ['role' => 'teacher'])->assertJsonPath('errors', ['school_uuids' => ['Choose at least one school.']]);
        $this->putJson("/api/users/{$uuid}", ['role' => 'teacher', 'school_uuids' => [$near->uuid]])->assertOk()->assertJsonPath('data.position', null)->assertJsonPath('data.schools.*.uuid', [$near->uuid]);
    }

    public function test_a_password_is_only_for_your_own_account(): void
    {
        $super = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create(['login_id' => 'tina', 'password' => 'Password-12345']);
        $this->actingAs($super);
        $message = 'They choose their own password with their link.';

        $this->postJson('/api/users', $this->teacher(['login_id' => 'new', 'password' => 'Another-secret-1']))->assertJsonPath('errors', ['password' => [$message]]);
        $this->putJson("/api/users/{$teacher->uuid}", ['password' => 'Another-secret-1'])->assertJsonPath('errors', ['password' => [$message]]);
        $this->postJson("/api/users/{$teacher->uuid}/check", ['step' => 'account', 'password' => 'Another-secret-1'])->assertJsonValidationErrors('password');
        // An empty one doesn't remove theirs.
        $this->putJson("/api/users/{$teacher->uuid}", ['password' => null])->assertOk()->assertJsonPath('data.has_password', true);
        $this->assertTrue(Hash::check('Password-12345', $teacher->refresh()->password));

        $this->putJson("/api/users/{$super->uuid}", ['password' => 'Another-secret-1'])->assertOk();
        $this->assertTrue(Hash::check('Another-secret-1', $super->refresh()->password));
        $this->putJson("/api/users/{$super->uuid}", ['is_active' => false])->assertStatus(422);
        $this->putJson("/api/users/{$super->uuid}", ['role' => 'teacher', 'school_uuids' => [UserFactory::school()->uuid]])->assertStatus(422);
        $this->assertTrue($super->refresh()->is_active);
    }

    public function test_a_link_stays_behind_when_the_email_address_changes(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $teacher = User::factory()->teacher()->create(['login_id' => 'tina', 'email' => 'tina@enj.example']);
        $token = Password::createToken($teacher);

        $this->putJson("/api/users/{$teacher->uuid}", ['email' => 'TINA@enj.example', 'first_name' => 'Tina'])->assertOk();
        $this->assertTrue(Password::tokenExists($teacher, $token));
        $this->putJson("/api/users/{$teacher->uuid}", ['email' => 'new@enj.example'])->assertOk();
        $this->assertFalse(Password::tokenExists($teacher, $token));
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_details_are_for_admins_and_lists_stay_quick(): void
    {
        $teachers = User::factory()->teacher()->count(3)->create(['login_id' => null]);
        $this->actingAs($teachers[0])->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.position', null)->assertJsonCount(1, 'data.schools')
            ->assertJsonMissingPath('data.phone')->assertJsonMissingPath('data.has_password')->assertJsonMissingPath('data.certificates')->assertJsonMissingPath('data.programs');

        $this->actingAs(User::factory()->admin()->create());
        $count = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/users?staff=1')->assertOk()->assertJsonStructure(['data' => ['*' => ['has_password', 'programs', 'schools']]]);

            return count(DB::getQueryLog());
        };
        $before = $count();
        foreach (User::factory()->teacher()->count(5)->create() as $teacher) {
            $teacher->personel->programs()->attach($this->program("P{$teacher->id}"));
        }
        User::factory()->student()->count(3)->create();
        $this->assertSame($before, $count());
    }

    public function test_the_security_log_names_fields_but_not_what_is_in_them(): void
    {
        $log = tempnam(sys_get_temp_dir(), 'log');
        config(['logging.channels.security' => ['driver' => 'single', 'path' => $log]]);
        UserFactory::school();
        $answer = $this->actingAs(User::factory()->admin()->create())->postJson('/api/users', $this->teacher([...self::DETAILS, ...self::TEACHING]))->assertCreated();
        parse_str(parse_url($answer->json('password_link.url'), PHP_URL_QUERY), $link);
        $this->putJson('/api/users/'.$answer->json('data.uuid'), ['current_address' => [...self::HOME, 'street' => 'Secret Street 5'], 'certificates' => self::TEACHING['certificates']])->assertOk();

        $text = file_get_contents($log);
        unlink($log);
        $this->assertStringContainsString('address', $text);
        foreach (['Secret Street', 'Rizal Street', '9771171913', 'Welding NC II', $link['token']] as $private) {
            $this->assertStringNotContainsString($private, $text);
        }
    }

    public function test_the_first_super_admin_types_their_own_password(): void
    {
        $this->artisan('admin:create')->expectsQuestion('First name', 'Dina')->expectsQuestion('Last name', 'Reyes')->expectsQuestion('Email', 'Dina@enj.example')
            ->expectsQuestion('User ID for the admin log in', 'Dina')->expectsQuestion('Password (at least 12 characters, letters and numbers)', 'My-own-secret-1')->assertSuccessful();

        $dina = User::firstWhere('login_id', 'dina');
        $this->assertTrue(Hash::check('My-own-secret-1', $dina->password));
        $this->assertSame(['super_admin', false], [$dina->role->value, $dina->must_change_password]);
    }

    public function test_the_form_can_come_with_files(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        UserFactory::school();
        $pdf = UploadedFile::fake()->createWithContent('NTTC.pdf', "%PDF-1.4\n%test");

        // This is how a form with files says that a list is empty.
        $this->post('/api/users', $this->teacher(['program_uuids' => '', 'certificates' => '', 'is_active' => '1', 'documents' => [['title' => 'NTTC', 'file' => $pdf, 'expires_on' => '2030-01-31']]]), ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.programs', [])->assertJsonPath('data.documents.0.expires_on', '2030-01-31');
    }

    public function test_registrars_do_not_learn_which_user_ids_exist(): void
    {
        User::factory()->teacher()->create(['login_id' => 'taken']);
        $this->actingAs(User::factory()->admin('school_registrar')->create());

        foreach (['taken', 'free'] as $id) {
            $this->postJson('/api/users/check', ['step' => 'account', 'login_id' => $id])->assertJsonMissingPath('errors.login_id');
        }
    }

    public function test_the_permanent_address_can_be_the_same(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $uuid = $this->postJson('/api/users', $this->teacher(['school_uuids' => [UserFactory::school()->uuid], 'current_address' => self::HOME, 'same_address' => true, 'permanent_address' => ['city' => 'ignored']]))->assertCreated()
            ->assertJsonPath('data.current_address', self::HOME)->assertJsonPath('data.permanent_address', self::HOME)->json('data.uuid');
        $url = "/api/users/{$uuid}";

        $this->putJson($url, ['permanent_address' => self::AWAY])->assertOk()->assertJsonPath('data.permanent_address', self::AWAY)->assertJsonPath('data.current_address', self::HOME);
        $this->putJson($url, ['same_address' => true])->assertOk()->assertJsonPath('data.permanent_address', self::HOME);
        $this->putJson($url, ['same_address' => true, 'current_address' => null])->assertOk()->assertJsonPath('data.current_address', null)->assertJsonPath('data.permanent_address', null);
    }

    public function test_an_address_exists_and_is_not_half_filled_in(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $check = fn (array $data) => $this->postJson('/api/users/check', ['step' => 'contact', 'role' => 'teacher', 'phone' => '0977 117 1913', ...$data]);

        $check([])->assertNoContent();
        $check(['current_address' => self::HOME, 'permanent_address' => self::AWAY])->assertNoContent();
        $check(['current_address' => ['street' => '12 Rizal Street']])->assertStatus(422)->assertJsonPath('errors', [
            'current_address.province' => ['Choose a province.'], 'current_address.city' => ['Choose a city or municipality.'], 'current_address.barangay' => ['Choose a barangay.'],
        ]);
        $check(['permanent_address' => [...self::HOME, 'province' => 'Cebu']])->assertStatus(422)->assertJsonFragment(['permanent_address.city' => ['Choose a city or municipality of this province.']]);
        // Only counted once.
        $this->assertCount(3, $check(['same_address' => true, 'current_address' => ['street' => 'x'], 'permanent_address' => ['street' => 'x']])->assertStatus(422)->json('errors'));
        $check(['current_address' => 'Davao'])->assertStatus(422)->assertJsonValidationErrors('current_address');
        $this->postJson('/api/users/check', ['step' => 'contact', 'role' => 'student', 'current_address' => self::HOME])->assertJsonValidationErrors('current_address');
    }

    public function test_the_office_can_choose_places(): void
    {
        $this->actingAs(User::factory()->admin('school_admin')->create());
        $this->getJson('/api/places')->assertOk();
        $this->getJson('/api/places/barangays?province=Cebu&city=San Fernando')->assertOk();
        $this->actingAs(User::factory()->admin('school_registrar')->create());
        $this->getJson('/api/places')->assertOk();
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/places')->assertForbidden();
    }
}

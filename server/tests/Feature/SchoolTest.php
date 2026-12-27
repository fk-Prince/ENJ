<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\Group;
use App\Models\Photo;
use App\Models\School;
use App\Models\SchoolDraft;
use App\Models\User;
use App\Service\PlaceService;
use App\Service\SchoolService;
use Database\Factories\UserFactory;
use Database\Seeders\SchoolSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** More schools use the same website. Courses are for all of them, but each office only works with its own people and classes. */
class SchoolTest extends TestCase
{
    private function far(): School
    {
        return School::firstOrCreate(['code' => 'FAR'], ['name' => 'Far School']);
    }

    public function test_super_admins_manage_schools(): void
    {
        $admin = User::factory()->admin('school_admin')->create();
        $this->actingAs(User::factory()->admin()->create());
        $data = $this->schoolData('NEAR', [
            'status' => 'opening_soon', 'street' => 'Main Street 1', 'zip_code' => '8000', 'latitude' => 7.109178, 'longitude' => 125.6156, 'phone' => '+639771171913', 'email' => 'near@enj.example',
            'floors_count' => 2, 'floor_area' => 450.5, 'rooms_count' => 8, 'capacity' => 200, 'building' => 'leased', 'lease_ends_on' => '2030-05-31',
            'deped_school_id' => '305001', 'permit_number' => 'SHS-1', 'permit_expires_on' => '2027-06-30',
        ]);

        $near = $this->postJson('/api/schools', $data)->assertCreated()->assertJson(['data' => [...$data, 'head' => null, 'personels_count' => 0, 'students_count' => 0, 'classes_count' => 0]])->json('data.uuid');
        $this->postJson('/api/schools', $data)->assertJsonValidationErrors(['name', 'code', 'deped_school_id']);
        $this->postJson('/api/schools', ['code' => str_repeat('X', 21)])->assertJsonPath('errors.name.0', 'Enter the school name.')
            ->assertJsonPath('errors.levels.0', 'Choose at least one level.')->assertJsonPath('errors.phone.0', 'Enter the phone number.')
            ->assertJsonValidationErrors(['code', 'status', 'province', 'city', 'barangay']);
        // A building that isn't leased has no lease.
        $this->putJson("/api/schools/{$near}", ['building' => 'owned'])->assertOk()->assertJsonPath('data.lease_ends_on', null);
        $this->putJson("/api/schools/{$near}", ['floors_count' => '2nd', 'floor_area' => 'big', 'rooms_count' => 0, 'capacity' => 1.5])
            ->assertJsonPath('errors.rooms_count.0', 'Enter 1 or more.')->assertJsonValidationErrors(['floors_count', 'floor_area', 'capacity']);
        $this->putJson("/api/schools/{$near}", ['capacity' => ''])->assertOk()->assertJsonPath('data.capacity', null)->assertJsonPath('data.floor_area', 450.5);
        $this->putJson("/api/schools/{$near}", ['name' => 'Next School'])->assertOk()->assertJsonPath('data.code', 'NEAR');
        $this->getJson('/api/schools')->assertJsonCount(2, 'data')->assertJsonPath('data.0.personels_count', 1);

        // Schools are made inactive, not deleted.
        $this->deleteJson("/api/schools/{$near}")->assertStatus(405);
        $this->putJson("/api/schools/{$near}", ['status' => 'inactive'])->assertOk()->assertJson(['data' => ['status' => 'inactive', 'name' => 'Next School', 'levels' => $data['levels'], 'barangay' => $data['barangay']]]);

        $this->far();
        $this->actingAs($admin)->getJson('/api/schools')->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'ENJ');
        $this->postJson('/api/schools', $data)->assertForbidden();
        $this->putJson("/api/schools/{$this->far()->uuid}", ['name' => 'X'])->assertForbidden();
    }

    public function test_a_school_has_its_own_logo_or_the_one_of_enj(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $picture = fn () => UploadedFile::fake()->createWithContent('logo.webp', file_get_contents(database_path('seeders/covers/course-math-800.webp')));
        $url = $this->postJson('/api/schools', [...$this->schoolData(), 'logo' => $picture()])->assertCreated()->assertJsonPath('data.uses_enj_logo', false)->json('data.logo_url');
        $this->assertNotNull($url);
        $school = School::firstWhere('code', 'NEAR');
        $link = "/api/schools/{$school->uuid}";

        $this->putJson($link, ['name' => 'Next School'])->assertOk()->assertJsonPath('data.logo_url', $url);
        $this->disk('public')->assertExists($first = $school->logo_path);
        $this->putJson($link, ['logo' => $picture()])->assertOk();
        $this->disk('public')->assertMissing($first)->assertExists($second = $school->refresh()->logo_path);

        // The ENJ logo takes the place of their own, even when both are sent.
        $this->putJson($link, ['uses_enj_logo' => true, 'logo' => $picture()])->assertOk()->assertJsonPath('data.uses_enj_logo', true)->assertJsonPath('data.logo_url', null);
        $this->disk('public')->assertMissing($second);
        $this->putJson($link, ['uses_enj_logo' => false, 'logo' => $picture()])->assertOk()->assertJsonPath('data.uses_enj_logo', false);
        $this->disk('public')->assertExists($third = $school->refresh()->logo_path);

        $this->putJson($link, ['logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>')])->assertJsonValidationErrors('logo');
        $this->disk('public')->assertExists($third);
    }

    public function test_phone_numbers_are_checked_for_their_country(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $link = "/api/schools/{$this->far()->uuid}";
        // Without a country code it is a number from the Philippines.
        foreach (['0977 117 1913' => '+639771171913', '9771171913' => '+639771171913', '+63 977 117 1913' => '+639771171913', '(082) 221 1234' => '+63822211234', '+1 202 555 0123' => '+12025550123', '+65 9123 4567' => '+6591234567'] as $typed => $saved) {
            $this->putJson($link, ['phone' => (string) $typed])->assertOk()->assertJsonPath('data.phone', $saved);
        }
        foreach (['123', '0977 117 191', '0977 117 19133', '+1 977 117 1913 0', '+999 123 4567', 'call me'] as $wrong) {
            $this->putJson($link, ['phone' => $wrong])->assertJsonPath('errors.phone.0', "This phone number isn't right. Check the country and the digits.");
        }
        $this->putJson($link, ['phone' => ''])->assertJsonPath('errors.phone.0', 'Enter the phone number.');
    }

    public function test_the_address_is_one_that_exists(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/places')->assertOk()->assertJsonCount(84, 'data')->assertJsonPath('data.Metro Manila.Quezon City', '1100')->assertJsonPath('data.Davao del Sur.Davao City', '8000');
        $this->getJson('/api/places/barangays?province=Cebu&city=San Fernando')->assertOk()->assertJsonFragment(['Balud']);
        $this->getJson('/api/places/barangays?province=Cebu&city=Davao City')->assertOk()->assertExactJson(['data' => []]);

        $link = "/api/schools/{$this->far()->uuid}";
        $this->putJson($link, ['province' => 'Cebu', 'city' => 'Davao City', 'barangay' => 'Buhangin'])->assertJsonPath('errors.city.0', 'Choose a city or municipality of this province.')->assertJsonValidationErrors('barangay');
        $this->putJson($link, ['city' => 'Cebu City'])->assertJsonPath('errors.province.0', 'Choose a province.');
        $this->putJson($link, ['province' => ['Cebu'], 'city' => ['x'], 'barangay' => ['x']])->assertJsonValidationErrors(['province', 'city', 'barangay']);
        $this->putJson($link, ['zip_code' => '80', 'deped_school_id' => '12345', 'latitude' => 51.5, 'longitude' => 0.1])->assertJsonPath('errors.deped_school_id.0', 'Enter exactly 6 digits.')->assertJsonValidationErrors(['zip_code', 'latitude', 'longitude']);
        $this->putJson($link, ['province' => 'Metro Manila', 'city' => 'Manila', 'barangay' => 'Barangay 1'])->assertOk()->assertJsonPath('data.city', 'Manila');
    }

    public function test_the_head_of_a_branch_works_at_a_school(): void
    {
        $student = User::factory()->student()->create(['last_name' => 'Reyes']);
        $teacher = User::factory()->teacher()->create(['first_name' => 'Nora', 'last_name' => 'Reyes']);
        User::factory()->teacher()->create(['last_name' => 'Reyes', 'is_active' => false]);
        $office = User::factory()->admin('school_admin')->create();
        $this->actingAs(User::factory()->admin()->create());
        $link = "/api/schools/{$this->far()->uuid}";

        $this->getJson('/api/users?staff=1&search=reyes')->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $teacher->uuid);
        $this->putJson($link, ['head_uuid' => $student->uuid])->assertJsonPath('errors.head_uuid.0', 'Choose someone from the staff.');
        $this->putJson($link, ['head_uuid' => $teacher->uuid])->assertOk()->assertJsonPath('data.head', ['uuid' => $teacher->uuid, 'name' => 'Nora Reyes']);
        $this->putJson($link, ['name' => 'Next School'])->assertJsonPath('data.head.name', 'Nora Reyes');
        $this->putJson($link, ['head_uuid' => null])->assertJsonPath('data.head', null);
        // Papers and leases are not for the office of a school.
        $this->actingAs($office)->getJson('/api/schools')->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.permit_number')->assertJsonMissingPath('data.0.head')->assertJsonMissingPath('data.0.documents');
    }

    public function test_each_step_of_the_form_is_checked_by_itself(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $far = $this->far();

        $this->postJson('/api/schools/check', ['step' => 'basics', ...$this->schoolData()])->assertNoContent();
        $this->assertSame(1, School::count());
        $this->postJson('/api/schools/check', ['step' => 'basics', 'name' => 'Far School'])->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'This school name is already used.')->assertJsonMissingPath('errors.province');
        $this->postJson("/api/schools/{$far->uuid}/check", ['step' => 'basics', ...$this->schoolData('FAR', ['name' => 'Far School'])])->assertNoContent();
        $this->postJson('/api/schools/check', ['step' => 'location'])->assertJsonValidationErrors(['province', 'city', 'barangay', 'phone'])->assertJsonMissingPath('errors.name');
        foreach (['facilities', 'legal'] as $step) {
            $this->postJson('/api/schools/check', ['step' => $step])->assertNoContent();
        }
        foreach (['review', ['basics'], null] as $wrong) {
            $this->postJson('/api/schools/check', ['step' => $wrong])->assertJsonValidationErrors('step');
        }
    }

    public function test_a_draft_is_kept_until_it_becomes_a_school(): void
    {
        $office = User::factory()->admin('school_admin')->create();
        $this->actingAs(User::factory()->admin()->create());
        $file = fn (string $name) => UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%test");
        $logo = fn () => UploadedFile::fake()->createWithContent('logo.webp', file_get_contents(database_path('seeders/covers/course-math-800.webp')));
        $send = fn (string $link, array $data) => $this->post($link, $data, ['Accept' => 'application/json']);

        // Half filled in, and even wrong.
        $empty = $this->postJson('/api/school-drafts', ['step' => 1])->assertCreated()->json('data.uuid');
        $draft = $send('/api/school-drafts', ['step' => 4, 'name' => 'Near School', 'phone' => '123', 'levels' => ['college'], 'uses_enj_logo' => '0', 'logo' => $logo(),
            'documents' => [['title' => 'Fire safety certificate', 'expires_on' => '2027-01-31', 'file' => $file('Fire.pdf')], ['title' => '', 'file' => $file('Lease.pdf')]],
        ])->assertCreated()->assertJson(['data' => ['step' => 4, 'form' => ['name' => 'Near School', 'phone' => '123', 'levels' => ['college'], 'uses_enj_logo' => false]]])
            ->assertJsonPath('data.documents.0.expires_on', '2027-01-31')->assertJsonMissingPath('data.documents.0.value')->json('data');
        $this->assertNotNull($draft['logo_url']);
        $this->getJson('/api/school-drafts')->assertJsonCount(2, 'data')->assertJsonPath('data.0.uuid', $draft['uuid']);
        $this->getJson('/api/schools')->assertJsonCount(1, 'data');
        $this->postJson('/api/school-drafts', ['step' => 1, 'name' => str_repeat('x', 256)])->assertJsonValidationErrors('name');
        [$fire, $lease] = $draft['documents'];
        $this->get("/api/school-drafts/{$draft['uuid']}/documents/{$fire['id']}")->assertOk()->assertDownload('Fire.pdf');
        $this->putJson("/api/school-drafts/{$draft['uuid']}", ['step' => 5, 'name' => 'Near', 'documents' => [['id' => $fire['id'], 'title' => 'Fire safety certificate', 'expires_on' => null]]])
            ->assertOk()->assertJsonCount(2, 'data.documents')->assertJsonPath('data.documents.0.expires_on', null)->assertJsonPath('data.logo_url', $draft['logo_url']);

        // Something is still wrong: the draft stays.
        $this->postJson('/api/schools', [...$this->schoolData(), 'phone' => '123', 'draft_uuid' => $draft['uuid']])->assertJsonValidationErrors('phone');
        $this->postJson('/api/schools', [...$this->schoolData(), 'uses_enj_logo' => false, 'draft_uuid' => $draft['uuid'], 'documents' => [['id' => $fire['id'], 'title' => 'Fire safety certificate', 'expires_on' => '2028-01-31']], 'removed_documents' => [$lease['id']]])
            ->assertCreated()->assertJsonPath('data.logo_url', $draft['logo_url'])->assertJsonCount(1, 'data.documents')->assertJsonPath('data.documents.0.expires_on', '2028-01-31');
        $this->assertCount(1, $this->disk('local')->allFiles('documents'));
        $this->getJson('/api/school-drafts')->assertJsonCount(1, 'data');
        $this->postJson('/api/schools', [...$this->schoolData('AGAIN'), 'draft_uuid' => $draft['uuid']])->assertNotFound();

        $this->deleteJson("/api/school-drafts/{$empty}")->assertNoContent();
        $gone = $send('/api/school-drafts', ['step' => 1, 'logo' => $logo(), 'documents' => [['title' => 'A', 'file' => $file('A.pdf')]]])->json('data.uuid');
        $this->deleteJson("/api/school-drafts/{$gone}")->assertNoContent();
        $this->assertCount(1, $this->disk('local')->allFiles('documents'));
        $this->assertCount(1, $this->disk('public')->allFiles('schools'));

        $this->actingAs($office);
        foreach ([['GET', 'school-drafts'], ['POST', 'school-drafts'], ['POST', 'schools/check']] as [$method, $address]) {
            $this->json($method, "/api/{$address}")->assertForbidden();
        }
    }

    public function test_a_draft_that_changed_meanwhile_loses_no_files(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $logo = UploadedFile::fake()->createWithContent('logo.webp', file_get_contents(database_path('seeders/covers/course-math-800.webp')));
        $file = UploadedFile::fake()->createWithContent('Fire.pdf', "%PDF-1.4\n%test");
        $service = app(SchoolService::class);
        $old = $service->saveDraft(null, ['step' => 4, 'data' => [], 'logo' => $logo, 'documents' => [['title' => 'Fire', 'file' => $file]]]);

        // A document was added after this request had read the draft.
        $service->saveDraft(SchoolDraft::find($old->id), ['step' => 4, 'data' => [], 'documents' => [['title' => 'Lease', 'file' => $file]]]);
        $school = $service->createSchool(['name' => 'Near', 'code' => 'NEAR', 'phone' => '09771171913'], $old);
        $this->assertCount(2, $school->documents);

        // It is a school now, so its files stay, also when the draft is used, saved or deleted again.
        foreach ([fn () => $service->createSchool(['name' => 'Two', 'code' => 'TWO', 'phone' => '09771171913'], $old), fn () => $service->saveDraft($old, ['step' => 1, 'data' => [], 'logo' => $logo]), fn () => $service->deleteDraft($old)] as $again) {
            try {
                $again();
                $this->fail('The draft was used twice.');
            } catch (ModelNotFoundException) {
            }
        }
        $this->assertCount(2, $this->disk('local')->allFiles('documents'));
        $this->assertCount(1, $this->disk('public')->allFiles('schools'));
        $this->assertDatabaseMissing('schools', ['code' => 'TWO']);
    }

    public function test_odd_input_is_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $check = fn (string $step, array $data) => $this->postJson('/api/schools/check', ['step' => $step, ...$data]);
        $this->postJson('/api/schools', $this->schoolData('FAR'))->assertCreated();
        $check('basics', ['name' => 'far school', 'code' => 'far', 'status' => 'active', 'levels' => ['college']])->assertJsonValidationErrors(['name', 'code']);
        $check('location', ['phone' => '0977 ABC 1913'])->assertJsonValidationErrors('phone');
        $check('location', ['street' => "\xFF"])->assertStatus(422);
        $this->getJson('/api/users?staff=1&search=%FF')->assertStatus(422);
        $away = User::factory()->teacher()->create(['is_active' => false]);
        $check('location', ['head_uuid' => $away->uuid])->assertJsonPath('errors.head_uuid.0', 'Choose someone from the staff.');
        $check('basics', ['name' => 'New', 'code' => 'NEW', 'status' => 'active', 'levels' => ['elementary']])->assertJsonPath('errors', ['levels.0' => ['Choose one from the list.']]);
        $check('location', ['head_uuid' => 'abc'])->assertJsonPath('errors.head_uuid.0', 'Choose one from the list.');
        $check('facilities', ['lease_ends_on' => '0000-01-01'])->assertJsonPath('errors.lease_ends_on.0', 'Check the year.');
        $this->postJson('/api/school-drafts', ['step' => 1, 'name' => "a\0b"])->assertStatus(422);

        $link = '/api/schools/'.$this->postJson('/api/schools', [...$this->schoolData(), 'latitude' => 7.1, 'longitude' => 125.6, 'building' => 'owned', 'lease_ends_on' => '2030-01-01'])
            ->assertCreated()->assertJsonPath('data.lease_ends_on', null)->json('data.uuid');
        $this->putJson($link, ['longitude' => null])->assertJsonValidationErrors('latitude');
        $this->putJson($link, ['lease_ends_on' => '2030-01-01'])->assertOk()->assertJsonPath('data.lease_ends_on', null);
        $this->putJson($link, ['latitude' => null, 'longitude' => null])->assertOk()->assertJsonPath('data.latitude', null);

        // A draft can have a document without a name, a school can't.
        $draft = $this->post('/api/school-drafts', ['step' => 4, 'documents' => [['title' => '', 'file' => UploadedFile::fake()->createWithContent('A.pdf', "%PDF-1.4\n%test")]]], ['Accept' => 'application/json'])->assertCreated()->json('data.uuid');
        $this->postJson('/api/schools', [...$this->schoolData('NEW'), 'draft_uuid' => $draft])->assertJsonPath('errors.documents.0', 'Give every document a name.');
        $this->getJson('/api/school-drafts')->assertJsonCount(1, 'data');
    }

    public function test_only_super_admins_have_no_school(): void
    {
        $far = $this->far();
        UserFactory::school();
        $super = User::factory()->admin()->create();
        $person = ['first_name' => 'Ana', 'last_name' => 'Cruz', 'email' => 'ana@enj.example', 'login_id' => 'ana', 'phone' => '0977 117 1913'];

        $this->actingAs($super)->getJson('/api/auth/me')->assertJsonPath('data.school', null);
        foreach (['teacher', 'school_registrar', 'school_admin'] as $role) {
            $this->postJson('/api/users', [...$person, 'role' => $role])->assertJsonValidationErrors('school_uuids');
            $this->postJson('/api/users', [...$person, 'role' => $role, 'school_uuids' => []])->assertJsonValidationErrors('school_uuids');
        }
        $this->postJson('/api/users', [...$person, 'role' => 'super_admin', 'school_uuids' => [$far->uuid]])->assertJsonValidationErrors('school_uuids');
        $this->assertSame(0, User::where('login_id', 'ana')->count());

        $ana = $this->postJson('/api/users', [...$person, 'role' => 'school_admin', 'school_uuids' => [$far->uuid]])->assertCreated()->assertJsonPath('data.school.code', 'FAR')->json('data.uuid');
        $this->putJson("/api/users/{$ana}", ['role' => 'super_admin'])->assertOk()->assertJsonPath('data.school', null);
        $this->assertSame([], User::firstWhere('uuid', $ana)->schoolIds());
        $this->putJson("/api/users/{$ana}", ['role' => 'teacher'])->assertJsonValidationErrors('school_uuids');
        $this->putJson("/api/users/{$ana}", ['role' => 'teacher', 'school_uuids' => [$far->uuid]])->assertOk()->assertJsonPath('data.school.code', 'FAR');
        $this->postJson('/api/users', ['role' => 'parent', 'first_name' => 'Cy', 'last_name' => 'Cruz', 'email' => 'cy@enj.example'])->assertCreated()->assertJsonPath('data.school', null);
    }

    public function test_someone_with_classes_does_not_change_schools(): void
    {
        $teacher = User::factory()->teacher()->create();
        $ana = User::factory()->student()->create();
        $this->course($teacher, [$ana]);
        $this->actingAs(User::factory()->admin()->create());

        $this->putJson("/api/users/{$teacher->uuid}", ['school_uuids' => [$this->far()->uuid]])->assertJsonValidationErrors('school_uuids');
        $this->putJson("/api/users/{$ana->uuid}", ['school_uuid' => $this->far()->uuid])->assertJsonValidationErrors('school_uuid');
        // What is over doesn't hold them.
        $this->term()->update(['is_open' => false]);
        $this->putJson("/api/users/{$ana->uuid}", ['school_uuid' => $this->far()->uuid])->assertOk()->assertJsonPath('data.school.code', 'FAR');
    }

    public function test_school_admins_only_work_with_their_own_school(): void
    {
        $ourTeacher = User::factory()->teacher()->create();
        [$teacher, $ana] = [User::factory()->teacher()->inSchool($this->far())->create(), User::factory()->student()->inSchool($this->far())->create()];
        $parent = User::factory()->create();
        $ana->guardians()->attach($parent, ['relationship' => 'mother']);
        $course = $this->course($teacher, [$ana]);
        $class = $this->firstClass($course);
        $lab = $this->activity($course, ['title' => 'Lab', 'due_at' => now()->addDay()]);
        $sent = $this->actingAs($ana)->postJson("/api/activities/{$lab->uuid}/submissions", ['file' => UploadedFile::fake()->createWithContent('a.txt', 'a')])->assertCreated()->json('data');
        $award = Award::create(['title' => 'Best', 'student_id' => $ana->id]);
        $photo = Photo::forceCreate(['user_id' => $ana->id, 'path' => 'photos/x.webp']);
        [$group, $forAll] = [Group::create(['name' => 'Band', 'school_id' => $this->far()->id]), Group::create(['name' => 'Everyone'])];
        $refused = [
            ['GET', "users/{$ana->uuid}"], ['PUT', "users/{$teacher->uuid}", ['first_name' => 'X']], ['PUT', "users/{$parent->uuid}", ['first_name' => 'X']], ['POST', "users/{$ana->uuid}/logout"],
            ['POST', "users/{$ana->uuid}/guardians", ['guardian_uuid' => $parent->uuid, 'relationship' => 'father']], ['DELETE', "users/{$ana->uuid}/guardians/{$parent->uuid}"],
            ['GET', "profiles/{$ana->uuid}"], ['GET', "profiles/{$ana->uuid}/friends"],
            ['PUT', "classes/{$class->uuid}", ['teacher_uuid' => '']], ['DELETE', "classes/{$class->uuid}"], ['GET', "classes/{$class->uuid}/students"],
            ['POST', "classes/{$class->uuid}/students", ['student_uuids' => [$ana->uuid]]], ['DELETE', "classes/{$class->uuid}/students/{$ana->uuid}"],
            ['PUT', "classes/{$class->uuid}/activities/{$lab->uuid}", ['is_given' => false]],
            ['PATCH', "submissions/{$sent['uuid']}", ['score' => 1]], ['GET', "files/{$sent['file']['uuid']}/download"],
            ['PUT', "awards/{$award->uuid}", ['title' => 'X']], ['DELETE', "awards/{$award->uuid}"],
            ['GET', "groups/{$group->uuid}"], ['PUT', "groups/{$group->uuid}", ['name' => 'X']], ['PUT', "groups/{$forAll->uuid}", ['name' => 'X']],
        ];

        $this->actingAs(User::factory()->admin('school_admin')->create());
        foreach ($refused as $request) {
            [$method, $address] = $request;
            $this->assertSame(403, $this->json($method, "/api/{$address}", $request[2] ?? [])->status(), "{$method} {$address}");
        }
        $this->deleteJson("/api/photos/{$photo->uuid}")->assertNotFound();
        $this->postJson('/api/awards', ['student_uuid' => $ana->uuid, 'title' => 'X'])->assertJsonValidationErrors('student_uuid');
        $this->postJson('/api/groups', ['name' => 'Ours', 'member_uuids' => [$ana->uuid]])->assertJsonValidationErrors('member_uuids');
        $this->postJson("/api/courses/{$course->uuid}/classes", ['year' => 1, 'teacher_uuid' => $teacher->uuid])->assertJsonValidationErrors('teacher_uuid');
        // The course is for all schools, but others use it.
        $this->assertNotEmpty($this->deleteJson("/api/courses/{$course->uuid}")->assertStatus(422)->json('message'));

        $this->assertSame([$ourTeacher->uuid], $this->getJson('/api/users')->json('data.*.uuid'));
        $this->getJson('/api/awards')->assertJsonCount(0, 'data');
        $this->getJson("/api/activities/{$lab->uuid}/submissions")->assertJsonCount(0, 'data');
        $this->getJson("/api/courses/{$course->uuid}")->assertOk()->assertJsonCount(0, 'data.classes');
        $this->getJson('/api/groups')->assertJsonCount(1, 'data')->assertJsonPath('data.0.can_edit', false);

        // Their own admin can do all of it.
        $this->actingAs(User::factory()->admin('school_admin')->inSchool($this->far())->create());
        $this->getJson("/api/profiles/{$ana->uuid}")->assertOk()->assertJsonPath('data.can_manage', true)->assertJsonPath('data.school.code', 'FAR');
        $this->patchJson("/api/submissions/{$sent['uuid']}", ['score' => 80])->assertOk();
        $this->putJson("/api/users/{$parent->uuid}", ['first_name' => 'May'])->assertOk();
        $this->putJson("/api/groups/{$group->uuid}", ['member_uuids' => [$ana->uuid]])->assertOk()->assertJsonPath('data.can_edit', true);
        $this->getJson('/api/users')->assertJsonCount(3, 'data');
    }

    public function test_groups_belong_to_one_school_or_to_all(): void
    {
        $registrar = User::factory()->admin('school_registrar')->create();
        $super = User::factory()->admin()->create();

        // With one school there is nothing to choose, only to turn off.
        $this->actingAs($super)->postJson('/api/groups', ['name' => 'A'])->assertCreated()->assertJsonPath('data.school.code', 'ENJ');
        $this->postJson('/api/groups', ['name' => 'B', 'school_uuid' => null])->assertCreated()->assertJsonPath('data.school', null);
        $this->postJson('/api/groups', ['name' => 'C', 'school_uuid' => $this->far()->uuid])->assertJsonPath('data.school.code', 'FAR');
        $this->postJson('/api/groups', ['name' => 'D'])->assertCreated()->assertJsonPath('data.school', null);
        $this->postJson('/api/groups', ['name' => 'D'])->assertJsonValidationErrors('name');

        $this->actingAs($registrar)->postJson('/api/groups', ['name' => 'C', 'school_uuid' => $this->far()->uuid])->assertCreated()->assertJsonPath('data.school.code', 'ENJ')->assertJsonPath('data.can_edit', true);
        $this->postJson('/api/groups', ['name' => 'A'])->assertJsonValidationErrors('name');
        $this->assertSame(['A', 'B', 'C', 'D'], $this->getJson('/api/groups')->json('data.*.name'));
    }

    public function test_people_of_different_schools_do_not_meet(): void
    {
        [$teacher, $admin] = [User::factory()->teacher()->create(), User::factory()->admin('school_admin')->create()];
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        [$farAdmin, $farStudent] = [User::factory()->admin('school_admin')->inSchool($this->far())->create(), User::factory()->student()->inSchool($this->far())->create()];
        $super = User::factory()->admin()->create();
        $parent = User::factory()->create();
        $ana->guardians()->attach($parent, ['relationship' => 'mother']);
        $this->course($teacher, [$ana, $ben]);

        $contacts = fn (User $user) => collect($this->actingAs($user)->getJson('/api/messages/contacts')->assertOk()->json('data.*.uuid'))->sort()->values()->all();
        $uuids = fn (User ...$people) => collect($people)->pluck('uuid')->sort()->values()->all();
        $this->assertSame($uuids($teacher, $admin, $ben, $super, $parent), $contacts($ana));
        $this->assertSame($uuids($teacher, $admin, $ana, $super), $contacts($parent));
        $this->assertSame($uuids($farAdmin, $super), $contacts($farStudent));
        $this->assertSame($uuids($farStudent, $super), $contacts($farAdmin));
        $this->assertCount(7, $contacts($super));

        foreach ([[$ana, $farAdmin], [$farAdmin, $ana], [$farAdmin, $parent], [$farStudent, $ana]] as [$from, $to]) {
            $this->actingAs($from)->postJson('/api/messages', ['recipient_uuid' => $to->uuid, 'subject' => 'Hi', 'body' => 'Hi'])->assertJsonValidationErrors('recipient_uuid');
            $this->getJson("/api/profiles/{$to->uuid}")->assertForbidden();
        }
    }

    public function test_the_branches_are_seeded_without_changing_what_is_there(): void
    {
        School::create(['name' => 'Davao', 'code' => 'ENJ-DC', 'phone' => '+639171234567', 'capacity' => 99]);
        $this->seed(SchoolSeeder::class);
        $this->seed(SchoolSeeder::class);

        $schools = School::orderBy('id')->get();
        $this->assertSame(['Davao', 'ENJ - Samal', 'ENJ - Tagum City'], $schools->pluck('name')->all());
        $this->assertSame([99, 250, 300], $schools->pluck('capacity')->all());
        foreach ($schools as $school) {
            $this->assertSame('active', $school->status->value);
            $place = $school->only(PlaceService::FIELDS);
            $this->assertTrue(Validator::make($place, app(PlaceService::class)->rules(['required'], $place['province'], $place['city']))->passes(), $school->name);
        }
    }
}

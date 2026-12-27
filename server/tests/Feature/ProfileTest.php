<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\Friendship;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    public function test_people_close_to_a_student_see_the_whole_profile(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create();
        $parent = User::factory()->createOne();
        $ana = User::factory()->student()->create();
        $course = $this->course($teacher, [$ana]);
        $ana->guardians()->attach($parent, ['relationship' => 'mother']);
        Award::create(['student_id' => $ana->id, 'course_id' => $course->id, 'title' => 'Best plate']);

        foreach ([$ana, $admin, $teacher, $parent] as $viewer) {
            $this->actingAs($viewer)->getJson("/api/profiles/{$ana->uuid}")->assertOk()
                ->assertJsonPath('data.can_view_all', true)
                ->assertJsonPath('data.email', $ana->email)
                ->assertJsonPath('data.awards.0.title', 'Best plate')
                ->assertJsonPath('data.parents.0.detail', 'Mother')
                ->assertJsonPath('data.courses.0.lessons_done', 0);
        }
        $this->actingAs($parent)->getJson("/api/profiles/{$parent->uuid}")->assertOk()->assertJsonPath('data.children.0.uuid', $ana->uuid);
        $this->actingAs($teacher)->getJson("/api/profiles/{$teacher->uuid}")->assertOk()->assertJsonPath('data.courses.0.uuid', $course->uuid);
    }

    public function test_a_profile_shows_who_is_online(): void
    {
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        $this->course(User::factory()->teacher()->create(), [$ana, $ben]);
        $isOnline = fn (User $person) => $this->getJson("/api/profiles/{$person->uuid}")->assertOk()->json('data.is_online');

        $this->actingAs($ana);
        $this->assertTrue($isOnline($ana));
        $this->assertFalse($isOnline($ben));
        DB::table('sessions')->insert(['id' => 'ben', 'user_id' => $ben->id, 'payload' => '', 'last_activity' => now()->subMinute()->timestamp]);
        $this->assertTrue($isOnline($ben));
        $this->travel(5)->minutes();
        $this->assertFalse($isOnline($ben));
    }

    public function test_classmates_see_only_what_they_share_and_strangers_nothing(): void
    {
        $teacher = User::factory()->teacher()->create();
        [$ana, $ben, $stranger] = User::factory()->student()->count(3)->create();
        $parent = User::factory()->createOne();
        $ana->guardians()->attach($parent, ['relationship' => 'mother']);
        $shared = $this->course($teacher, [$ana, $ben]);
        $this->course(User::factory()->teacher()->create(), [$ana], 'Private course');
        Award::create(['student_id' => $ana->id, 'title' => 'Best plate']);

        $data = $this->actingAs($ben)->getJson("/api/profiles/{$ana->uuid}")->assertOk()->assertJsonPath('data.can_view_all', false)
            ->assertJsonCount(1, 'data.courses')->assertJsonPath('data.courses.0.uuid', $shared->uuid)->json('data');
        foreach (['email', 'last_login_at', 'student_number', 'awards', 'parents'] as $private) {
            $this->assertArrayNotHasKey($private, $data);
        }
        $this->assertArrayNotHasKey('lessons_done', $data['courses'][0]);
        $this->getJson("/api/profiles/{$teacher->uuid}")->assertOk()->assertJsonMissingPath('data.email');
        $this->getJson("/api/profiles/{$parent->uuid}")->assertForbidden();

        $this->actingAs($stranger)->getJson("/api/profiles/{$ana->uuid}")->assertForbidden();
        $friendship = Friendship::create(['requester_id' => $stranger->id, 'addressee_id' => $ana->id]);
        $this->getJson("/api/profiles/{$ana->uuid}")->assertForbidden();
        $friendship->forceFill(['accepted_at' => now()])->save();
        $this->getJson("/api/profiles/{$ana->uuid}")->assertOk()->assertJsonCount(0, 'data.courses');
        $ana->update(['is_active' => false]);
        $this->getJson("/api/profiles/{$ana->uuid}")->assertForbidden();
    }

    public function test_people_change_only_their_own_about_and_photo(): void
    {
        Storage::fake('public');
        $ana = User::factory()->student()->create(['first_name' => 'Ana']);

        $this->actingAs($ana)->putJson('/api/profile', ['about' => 'I like welding.', 'first_name' => 'Boss', 'is_active' => false])
            ->assertOk()->assertJsonPath('data.about', 'I like welding.')->assertJsonPath('data.first_name', 'Ana')->assertJsonPath('data.is_active', true);
        $this->put('/api/profile', ['photo' => UploadedFile::fake()->createWithContent('me.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='))], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.about', 'I like welding.');
        $this->disk('public')->assertExists($ana->refresh()->photo_path);
        $this->putJson('/api/profile', ['about' => str_repeat('a', 1001)])->assertJsonPath('errors.about.0', 'Use at most 1000 characters.');
        $this->putJson('/api/profile', ['about' => null])->assertOk()->assertJsonPath('data.about', null);
    }

    public function test_admins_can_log_someone_out_everywhere(): void
    {
        $admin = User::factory()->admin()->create();
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        foreach ([$ana, $ben] as $student) {
            DB::table('sessions')->insert(['id' => "s{$student->id}", 'user_id' => $student->id, 'payload' => '', 'last_activity' => time()]);
        }
        $ana->forceFill(['remember_token' => 'old'])->save();

        $this->actingAs($ben)->postJson("/api/users/{$ana->uuid}/logout")->assertForbidden();
        $this->actingAs($admin)->postJson("/api/users/{$ana->uuid}/logout")->assertNoContent();
        $this->assertDatabaseMissing('sessions', ['user_id' => $ana->id]);
        $this->assertDatabaseHas('sessions', ['user_id' => $ben->id]);
        $this->assertNotSame('old', $ana->refresh()->remember_token);
        $this->postJson("/api/users/{$admin->uuid}/logout")->assertStatus(422);
    }

    public function test_form_errors_are_in_plain_words(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->postJson('/api/courses')
            ->assertJsonPath('errors.code.0', 'Enter the course code.')
            ->assertJsonPath('errors.programs.0', 'Choose at least one program.')
            ->assertJsonMissingPath('errors.teacher_uuid');
        $this->postJson('/api/users', ['role' => 'student', 'email' => $admin->email, 'first_name' => str_repeat('a', 101)])
            ->assertJsonPath('errors.email.0', 'This email address is already used.')
            ->assertJsonPath('errors.first_name.0', 'Use at most 100 characters.')
            ->assertJsonPath('errors.last_name.0', 'Enter the last name.')
            ->assertJsonPath('errors.level.0', 'Choose a program.');
    }
}

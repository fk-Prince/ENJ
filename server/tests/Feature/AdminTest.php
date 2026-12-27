<?php

namespace Tests\Feature;

use App\Models\Award;
use App\Models\User;
use App\Service\FileService;
use App\Service\SubmissionService;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AdminTest extends TestCase
{
    public function test_groups_are_seen_by_their_members_while_active(): void
    {
        $admin = User::factory()->admin()->create();
        [$ana, $ben] = User::factory()->student()->count(2)->create();

        $this->actingAs($ana)->postJson('/api/groups', ['name' => 'Mine'])->assertForbidden();
        $uuid = $this->actingAs($admin)->postJson('/api/groups', ['name' => 'Tech-voc', 'member_uuids' => [$ana->uuid]])
            ->assertCreated()->assertJsonPath('data.members_count', 1)->assertJsonPath('data.members.0.uuid', $ana->uuid)->json('data.uuid');
        $this->postJson('/api/groups', ['name' => 'Tech-voc'])->assertJsonValidationErrors('name');
        $this->postJson('/api/groups', ['name' => 'X', 'member_uuids' => ['019b0000-0000-7000-8000-000000000000']])->assertJsonValidationErrors('member_uuids');

        $this->actingAs($ana)->getJson('/api/groups')->assertJsonCount(1, 'data');
        $this->getJson('/api/notifications')->assertJsonPath('data.0.text', 'You are now in the group Tech-voc');
        $this->getJson("/api/groups/{$uuid}")->assertOk()->assertJsonMissingPath('data.members.0.email');
        $this->actingAs($ben)->getJson('/api/groups')->assertJsonCount(0, 'data');
        $this->getJson("/api/groups/{$uuid}")->assertForbidden();

        $this->actingAs($admin)->putJson("/api/groups/{$uuid}", ['is_active' => false])->assertOk()->assertJsonPath('data.members_count', 1);
        $this->getJson('/api/groups')->assertJsonCount(1, 'data')->assertJsonPath('data.0.is_active', false);
        $this->actingAs($ana)->getJson('/api/groups')->assertJsonCount(0, 'data');
        $this->getJson("/api/groups/{$uuid}")->assertForbidden();
    }

    public function test_awards_are_private_to_the_student(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create();
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        $course = $this->course($teacher, [$ana]);

        $this->actingAs($admin)->postJson('/api/awards', ['student_uuid' => $teacher->uuid, 'title' => 'Best'])->assertJsonValidationErrors('student_uuid');
        $uuid = $this->postJson('/api/awards', ['student_uuid' => $ana->uuid, 'title' => 'Best plate', 'course_uuid' => $course->uuid])
            ->assertCreated()->assertJsonPath('data.course.title', 'Welding')->json('data.uuid');
        $this->putJson("/api/awards/{$uuid}", ['title' => 'Better plate', 'course_uuid' => null])->assertOk()->assertJsonPath('data.course', null)->assertJsonPath('data.student.uuid', $ana->uuid);

        $this->actingAs($ana)->getJson('/api/awards')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Better plate');
        $this->deleteJson("/api/awards/{$uuid}")->assertForbidden();
        $this->actingAs($ben)->getJson('/api/awards')->assertJsonCount(0, 'data');
        $this->actingAs($teacher)->getJson('/api/awards')->assertForbidden();
        $this->actingAs($admin)->deleteJson("/api/awards/{$uuid}")->assertNoContent();
        $this->assertSame(0, Award::count());
    }

    public function test_mastery_is_the_average_of_graded_activities(): void
    {
        $teacher = User::factory()->teacher()->create();
        $ana = User::factory()->student()->create();
        $course = $this->course($teacher, [$ana]);
        foreach ([[40, 50], [30, 100], [null, 100]] as [$score, $max]) {
            $activity = $this->activity($course, ['title' => 'Quiz', 'due_at' => now()->addDay(), 'max_score' => $max]);
            $submission = app(SubmissionService::class)->submit($activity, $this->firstClass($course), $ana, UploadedFile::fake()->createWithContent('a.txt', 'a'));
            if ($score !== null) {
                app(SubmissionService::class)->grade($submission, $teacher, $score, null);
            }
        }

        $this->actingAs($ana)->getJson('/api/mastery')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.percent', 55)->assertJsonPath('data.0.graded_count', 2)->assertJsonPath('data.0.course.title', 'Welding');
        $course->update(['is_active' => false]);
        $this->getJson('/api/mastery')->assertJsonCount(0, 'data');
    }

    public function test_a_course_that_is_turned_off_disappears_for_students(): void
    {
        $admin = User::factory()->admin()->create();
        $ana = User::factory()->student()->create();
        $course = $this->course($admin, [$ana]);

        $this->actingAs($admin)->putJson("/api/courses/{$course->uuid}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->getJson('/api/courses')->assertJsonCount(1, 'data');
        $this->actingAs($ana)->getJson('/api/courses')->assertJsonCount(0, 'data');
        $this->getJson("/api/courses/{$course->uuid}")->assertForbidden();
        $this->actingAs($admin)->putJson("/api/courses/{$course->uuid}", ['is_active' => true])->assertOk();
        $this->actingAs($ana)->getJson('/api/courses')->assertJsonCount(1, 'data');
    }

    public function test_shared_files_can_be_renamed_and_moved(): void
    {
        $admin = User::factory()->admin()->create();
        [$teacher, $other] = User::factory()->teacher()->count(2)->create();
        $mine = $this->course($teacher, title: 'Mine');
        $theirs = $this->course($other, title: 'Theirs');
        $file = $this->actingAs($teacher)->postJson('/api/shared-files', ['file' => UploadedFile::fake()->createWithContent('Chart.txt', 'a'), 'shelf' => 'catalog', 'course_uuid' => $mine->uuid])->assertCreated()->json('data.uuid');

        $this->putJson("/api/shared-files/{$file}", ['name' => 'Symbols.exe', 'course_uuid' => $mine->uuid])->assertOk()->assertJsonPath('data.name', 'Symbols.exe.txt');
        $this->putJson("/api/shared-files/{$file}", ['name' => 'Symbols.txt', 'course_uuid' => $theirs->uuid])->assertForbidden();
        $this->actingAs($other)->putJson("/api/shared-files/{$file}", ['name' => 'X', 'course_uuid' => $theirs->uuid])->assertForbidden();
        $this->actingAs($admin)->putJson("/api/shared-files/{$file}", ['name' => 'Symbols.txt', 'course_uuid' => null])->assertOk()->assertJsonPath('data.name', 'Symbols.txt')->assertJsonPath('data.course', null);
        $this->getJson('/api/files?shelf=catalog')->assertJsonPath('data.0.can_edit', true);
        $this->actingAs($other)->getJson('/api/files?shelf=catalog')->assertJsonPath('data.0.can_edit', false);

        $private = app(FileService::class)->store(UploadedFile::fake()->createWithContent('b.txt', 'b'), $teacher);
        $this->actingAs($admin)->putJson("/api/shared-files/{$private->uuid}", ['name' => 'X'])->assertNotFound();
    }

    public function test_an_account_can_get_a_photo(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $parent = ['role' => 'parent', 'first_name' => 'Cy', 'last_name' => 'Lopez', 'email' => 'cy@enj.example'];
        $image = fn () => new UploadedFile(database_path('seeders/photos/admin.webp'), 'me.webp', null, null, true);

        $this->postJson('/api/users', [...$parent, 'photo' => new UploadedFile(base_path('composer.json'), 'me.webp', null, null, true)])->assertJsonValidationErrors('photo');
        $uuid = $this->postJson('/api/users', [...$parent, 'photo' => $image()])->assertCreated()->json('data.uuid');
        $first = User::firstWhere('uuid', $uuid)->photo_path;
        $this->disk('public')->assertExists($first);
        $this->putJson("/api/users/{$uuid}", ['first_name' => 'Cyrus'])->assertOk();
        $this->assertSame($first, User::firstWhere('uuid', $uuid)->photo_path);
        $this->putJson("/api/users/{$uuid}", ['photo' => $image()])->assertOk();
        $this->disk('public')->assertMissing($first);
    }
}

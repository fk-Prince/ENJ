<?php

namespace Tests\Feature;

use App\Models\File;
use App\Models\User;
use App\Service\FileService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FileTest extends TestCase
{
    private function upload(string $name = 'Notes.txt', string $text = 'hello'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $text);
    }

    public function test_a_locker_is_private(): void
    {
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        $uuid = $this->actingAs($ana)->postJson('/api/locker', ['files' => [$this->upload(), $this->upload('Plan.pdf')]])->assertCreated()->json('data.0.uuid');
        $this->getJson('/api/files?shelf=locker')->assertJsonCount(2, 'data')->assertJsonPath('data.0.in_locker', true);

        $download = $this->get("/api/files/{$uuid}/download")->assertOk()->assertDownload('Notes.txt');
        $this->assertSame('hello', $download->streamedContent());

        foreach ([$ben, User::factory()->admin()->create()] as $user) {
            $this->actingAs($user)->getJson("/api/files/{$uuid}/download")->assertForbidden();
            $this->actingAs($user)->putJson("/api/locker/{$uuid}")->assertForbidden();
        }
        $this->actingAs($ben)->getJson('/api/files?shelf=locker')->assertJsonCount(0, 'data');
    }

    public function test_files_go_to_the_elms_bucket_once_cloudflare_is_set_up(): void
    {
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        $add = fn (string $name) => $this->actingAs($ana)->postJson('/api/locker', ['files' => [$this->upload($name)]])->assertCreated()->json('data.0.uuid');
        $before = $add('Before.txt');
        Storage::fake('r2');
        Storage::fake('r2_portal');
        config(['filesystems.disks.r2.bucket' => 'enj', 'filesystems.disks.r2_portal.bucket' => 'enj-portal']);
        $after = $add('After.txt');
        $this->assertCount(1, $this->disk('local')->allFiles());
        $this->artisan('images:to-cloudflare')->assertSuccessful();
        $this->assertEqualsCanonicalizing(File::pluck('path')->all(), $this->disk('r2')->allFiles());
        $this->assertSame([], $this->disk('r2_portal')->allFiles());
        foreach ([$before, $after] as $uuid) {
            $this->assertSame('hello', $this->actingAs($ana)->get("/api/files/{$uuid}/download")->assertOk()->streamedContent());
            $this->actingAs($ben)->getJson("/api/files/{$uuid}/download")->assertForbidden();
        }

        $this->actingAs($ana)->deleteJson("/api/locker/{$after}")->assertNoContent();
        $this->travel(2)->days();
        $this->artisan('files:prune')->assertSuccessful();
        $this->assertSame([File::sole()->path], $this->disk('r2')->allFiles());
    }

    public function test_message_files_open_with_a_private_cloudflare_link(): void
    {
        config(['filesystems.disks.r2' => ['key' => 'key', 'secret' => 'secret', 'bucket' => 'enj', 'endpoint' => 'https://abc.r2.cloudflarestorage.com'] + config('filesystems.disks.r2')]);
        $real = Storage::disk('r2');
        $fake = Storage::fake('r2');
        $fake->buildTemporaryUrlsUsing(fn ($path, $until, $options) => $real->temporaryUrl($path, $until, $options));
        $ana = User::factory()->student()->create();
        $open = function (string $name) use ($ana) {
            $file = app(FileService::class)->store($this->upload($name), $ana);
            parse_str(parse_url($link = app(FileService::class)->open($file)->headers->get('Location'), PHP_URL_QUERY), $query);
            $this->assertStringStartsWith("https://abc.r2.cloudflarestorage.com/enj/{$file->path}?", $link);
            $this->assertSame('3600', $query['X-Amz-Expires']);

            return [$query['response-content-type'], $query['response-content-disposition']];
        };
        $this->assertSame(['audio/mpeg', 'inline'], $open('Voice.mp3'));
        [$type, $as] = $open('Año 100%.txt');
        $this->assertSame('application/octet-stream', $type);
        $this->assertStringStartsWith('attachment; filename="Ano 100.txt"', $as);
    }

    public function test_dangerous_and_too_large_files_are_refused(): void
    {
        $this->actingAs(User::factory()->student()->create());

        foreach (['shell.php', 'page.html', 'run.exe', 'image.svg', 'noextension'] as $name) {
            $this->postJson('/api/locker', ['files' => [$this->upload($name)]])->assertJsonValidationErrors('files.0');
        }
        $this->postJson('/api/locker', ['files' => [UploadedFile::fake()->create('big.pdf', 36 * 1024)]])->assertJsonValidationErrors('files.0');
        $this->assertSame(0, File::count());
    }

    public function test_removing_can_be_undone_for_a_day(): void
    {
        $ana = User::factory()->student()->create();
        $uuid = $this->actingAs($ana)->postJson('/api/locker', ['files' => [$this->upload()]])->json('data.0.uuid');
        $path = File::sole()->path;
        $this->travel(5)->days();

        $this->deleteJson("/api/locker/{$uuid}")->assertNoContent();
        $this->artisan('files:prune');
        $this->putJson("/api/locker/{$uuid}")->assertNoContent();
        $this->travel(2)->days();
        $this->artisan('files:prune');
        $this->getJson('/api/files?shelf=locker')->assertJsonCount(1, 'data');

        $this->deleteJson("/api/locker/{$uuid}");
        $this->travel(2)->days();
        $this->artisan('files:prune');
        $this->assertSame(0, File::count());
        $this->disk('local')->assertMissing($path);
    }

    public function test_school_and_catalog_shelves(): void
    {
        [$teacher, $other] = User::factory()->teacher()->count(2)->create();
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        $course = $this->course($teacher, [$ana]);
        $catalog = fn () => ['file' => $this->upload('Sheet.pdf'), 'shelf' => 'catalog', 'course_uuid' => $course->uuid];

        $this->actingAs($ana)->postJson('/api/shared-files', $catalog())->assertForbidden();
        $this->actingAs($other)->postJson('/api/shared-files', $catalog())->assertForbidden();
        $this->actingAs($teacher)->postJson('/api/shared-files', ['file' => $this->upload(), 'shelf' => 'school'])->assertForbidden();
        $sheet = $this->actingAs($teacher)->postJson('/api/shared-files', $catalog())->assertCreated()->json('data.uuid');
        $this->actingAs(User::factory()->admin()->create())->postJson('/api/shared-files', ['file' => $this->upload('Handbook.pdf'), 'shelf' => 'school'])->assertCreated();

        $this->actingAs($ben)->getJson('/api/files?shelf=catalog')->assertJsonCount(0, 'data');
        $this->getJson("/api/files/{$sheet}/download")->assertForbidden();
        $this->getJson('/api/files?shelf=school')->assertJsonCount(1, 'data');

        $this->actingAs($ana)->getJson('/api/files?shelf=catalog')->assertJsonPath('data.0.in_locker', false)->assertJsonPath('data.0.course.title', 'Welding');
        $this->putJson("/api/locker/{$sheet}")->assertNoContent();
        $this->getJson('/api/files?shelf=catalog')->assertJsonPath('data.0.in_locker', true);
        $this->deleteJson("/api/shared-files/{$sheet}")->assertForbidden();
        $this->actingAs($other)->deleteJson("/api/shared-files/{$sheet}")->assertForbidden();
        $this->actingAs($teacher)->deleteJson("/api/shared-files/{$sheet}")->assertNoContent();
        $this->actingAs($ana)->get("/api/files/{$sheet}/download")->assertOk();
    }

    public function test_submitting_and_grading(): void
    {
        [$teacher, $other] = User::factory()->teacher()->count(2)->create();
        [$ana, $ben, $outsider] = User::factory()->student()->count(3)->create();
        $course = $this->course($teacher, [$ana, $ben]);
        $activity = $this->activity($course, ['title' => 'Plate 6', 'due_at' => now()->addDay(), 'max_score' => 50]);
        $url = "/api/activities/{$activity->uuid}/submissions";

        $this->actingAs($outsider)->postJson($url, ['file' => $this->upload()])->assertForbidden();
        $this->actingAs($teacher)->postJson($url, ['file' => $this->upload()])->assertForbidden();
        $first = $this->actingAs($ana)->postJson($url, ['file' => $this->upload('First.pdf')])->assertCreated()->json('data');
        $again = $this->postJson($url, ['file' => $this->upload('Final.pdf')])->assertCreated()->json('data');
        $this->assertSame($first['uuid'], $again['uuid']);
        $this->getJson('/api/files?shelf=uploads')->assertJsonCount(2, 'data')->assertJsonPath('data.0.name', 'Final.pdf')->assertJsonPath('data.0.course.title', 'Welding')->assertJsonPath('data.1.name', 'First.pdf');
        $this->getJson('/api/activities')->assertJsonCount(0, 'data');

        // A classmate sees neither the submission nor the file.
        $this->actingAs($ben)->getJson("/api/activities/{$activity->uuid}")->assertJsonPath('data.submission', null);
        $this->getJson("/api/files/{$again['file']['uuid']}/download")->assertForbidden();
        $this->actingAs($other)->getJson("/api/files/{$again['file']['uuid']}/download")->assertForbidden();
        $this->patchJson("/api/submissions/{$again['uuid']}", ['score' => 1])->assertForbidden();

        $this->actingAs($ana)->patchJson("/api/submissions/{$again['uuid']}", ['score' => 50])->assertForbidden();
        $this->actingAs($teacher)->get("/api/files/{$again['file']['uuid']}/download")->assertOk();
        $this->getJson($url)->assertJsonCount(1, 'data')->assertJsonPath('data.0.student.uuid', $ana->uuid);
        $this->patchJson("/api/submissions/{$again['uuid']}", ['score' => 51])->assertJsonValidationErrors('score');
        $this->patchJson("/api/submissions/{$again['uuid']}", ['score' => 45.5, 'feedback' => 'Good'])->assertOk()->assertJsonPath('data.score', 45.5);

        $this->actingAs($ana)->postJson($url, ['file' => $this->upload()])->assertStatus(409);
        $this->getJson("/api/activities/{$activity->uuid}")->assertJsonPath('data.submission.feedback', 'Good');
        $this->assertStringContainsString('Graded: Plate 6', $ana->notifications()->latest('id')->first()->text);
    }
}

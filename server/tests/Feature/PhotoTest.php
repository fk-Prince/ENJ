<?php

namespace Tests\Feature;

use App\Contracts\ImageStorage;
use App\Models\Course;
use App\Models\Photo;
use App\Models\User;
use App\Service\PhotoService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhotoTest extends TestCase
{
    public function test_the_seeder_only_adds_the_admin_with_a_photo(): void
    {
        config(['elms.seed_admin_password' => 'password']);
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $admin = User::sole();
        $this->assertSame('Prince Sestoso', $admin->name);
        $this->assertStringStartsWith('$2y$', $admin->getAuthPassword());
        $this->assertTrue(Hash::check('password', $admin->getAuthPassword()));
        $this->assertSame(0, DB::table('courses')->count());
        $this->disk('public')->assertExists($admin->photo_path);
        $this->actingAs($admin)->getJson('/api/auth/me')->assertJsonPath('data.photo_url', $this->disk('public')->url($admin->photo_path));
    }

    public function test_a_new_photo_replaces_the_old_one(): void
    {
        $user = User::factory()->student()->create();
        $this->actingAs($user)->getJson('/api/auth/me')->assertJsonPath('data.photo_url', null);

        app(PhotoService::class)->change($user, 'one');
        $old = $user->photo_path;
        app(PhotoService::class)->change($user, 'two');

        $this->disk('public')->assertMissing($old);
        $this->assertSame('two', $this->disk('public')->get($user->photo_path));
    }

    public function test_cloudflare_links_are_signed_and_expire(): void
    {
        config(['filesystems.disks.r2' => ['key' => 'key', 'secret' => 'secret', 'bucket' => 'enj', 'endpoint' => 'https://abc.r2.cloudflarestorage.com'] + config('filesystems.disks.r2')]);
        $user = User::factory()->create()->forceFill(['photo_path' => 'photos/a.webp']);

        $url = app(ImageStorage::class)->url($user->photo_path);
        $this->assertStringStartsWith('https://abc.r2.cloudflarestorage.com/enj/photos/a.webp?', $url);
        // 3599 when the clock moves on to the next second in between.
        $this->assertMatchesRegularExpression('/X-Amz-Expires=(3600|3599)&/', $url);
        $this->assertStringContainsString('X-Amz-Signature=', $url);
    }

    public function test_every_picture_goes_to_cloudflare_and_the_database_only_has_its_path(): void
    {
        $admin = User::factory()->admin()->create();
        app(PhotoService::class)->change($admin, 'from before');
        config(['filesystems.disks.r2.bucket' => 'enj']);
        Storage::fake('r2');
        $this->artisan('images:to-cloudflare')->assertSuccessful();
        $this->disk('r2')->assertExists($admin->photo_path);

        $picture = fn () => UploadedFile::fake()->createWithContent('a.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
        $json = ['Accept' => 'application/json'];
        $this->actingAs($admin)->put('/api/profile', ['photo' => $picture()], $json)->assertOk();
        $this->post('/api/photos', ['photos' => [$picture()]], $json)->assertCreated();
        $this->post('/api/courses', ['title' => 'Welding', 'code' => 'W1', 'programs' => [$this->program()->uuid], 'cover' => $picture()], $json)->assertCreated();

        $paths = [$admin->refresh()->photo_path, Photo::sole()->path, Course::sole()->cover_path];
        foreach (['photos', 'gallery', 'covers'] as $index => $folder) {
            $this->assertMatchesRegularExpression("~^{$folder}/[0-9a-f-]{36}\.png$~", $paths[$index]);
        }
        $this->assertEqualsCanonicalizing($paths, $this->disk('r2')->allFiles());
        $this->assertSame([], $this->disk('local')->allFiles());
        $this->get('/api/photos/'.Photo::sole()->uuid.'/image')->assertRedirect();
    }
}

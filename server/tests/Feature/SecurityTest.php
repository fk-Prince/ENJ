<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    private function upload(string $name, string $content)
    {
        return $this->postJson('/api/locker', ['files' => [UploadedFile::fake()->createWithContent($name, $content)]]);
    }

    public function test_every_api_route_needs_a_log_in(): void
    {
        $open = ['api/auth/microsoft/url', 'api/auth/admin/login', 'api/auth/forgot-password', 'api/auth/reset-password'];
        $checked = 0;

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/') || in_array($route->uri(), $open, true)) {
                continue;
            }
            $this->json($route->methods()[0], preg_replace('/\{\w+\}/', '019b0000-0000-7000-8000-000000000000', $route->uri()))->assertUnauthorized();
            $checked++;
        }
        $this->assertGreaterThan(50, $checked);
    }

    public function test_answers_have_the_security_headers(): void
    {
        $this->getJson('/api/auth/me')->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Content-Security-Policy');
    }

    public function test_guessing_from_many_computers_is_stopped(): void
    {
        config(['auth.timebox_duration' => 1000]);
        $admin = User::factory()->admin()->create();
        $try = fn (int $computer, string $password) => $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$computer}"])
            ->postJson('/api/auth/admin/login', ['user_id' => $admin->login_id, 'password' => $password]);

        for ($i = 1; $i <= 20; $i++) {
            $try($i, 'wrong')->assertStatus(422);
        }
        $try(99, 'Password-12345')->assertStatus(429);
        $this->travel(16)->minutes();
        $try(99, 'Password-12345')->assertOk();
    }

    public function test_renamed_programs_and_web_pages_are_refused(): void
    {
        $this->actingAs(User::factory()->student()->create());
        $page = '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>';

        $this->upload('homework.pdf', "MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xff\xff\x00\x00".str_repeat("\x00", 44)."\x40\x00\x00\x00PE\x00\x00\x64\x86")->assertJsonValidationErrors('files.0');
        $this->upload('photo.jpg', $page)->assertJsonValidationErrors('files.0');

        // Code for a class is fine as text, and is only ever downloaded, never shown as a page.
        $uuid = $this->upload('my-page.txt', $page)->assertCreated()->json('data.0.uuid');
        $this->get("/api/files/{$uuid}/download")->assertDownload('my-page.txt')->assertHeader('Content-Type', 'application/octet-stream');
    }

    public function test_storage_per_person_is_limited(): void
    {
        config(['elms.max_storage_mb' => 1]);
        $this->actingAs(User::factory()->student()->create());

        $this->upload('a.txt', str_repeat('a', 700 * 1024))->assertCreated();
        $this->upload('b.txt', str_repeat('b', 700 * 1024))->assertStatus(422);
        $this->assertSame(1, DB::table('files')->count());
    }

    public function test_an_admin_always_keeps_a_log_in(): void
    {
        $admin = User::factory()->admin()->create();
        $teacher = User::factory()->teacher()->create(['login_id' => null, 'password' => null]);
        $this->actingAs($admin);

        $this->putJson("/api/users/{$admin->uuid}", ['login_id' => null])->assertJsonValidationErrors('login_id');
        $this->putJson("/api/users/{$admin->uuid}", ['password' => null])->assertJsonValidationErrors('password');
        $this->putJson("/api/users/{$admin->uuid}", ['first_name' => 'Ana'])->assertOk();
        // Nobody types a password for someone else.
        $this->putJson("/api/users/{$teacher->uuid}", ['login_id' => 'ben', 'password' => 'Password-12345'])->assertJsonValidationErrors('password');
        $this->assertNull($teacher->fresh()->password);
    }

    public function test_a_new_password_cancels_remember_me_cookies(): void
    {
        $admin = User::factory()->admin()->create();
        $admin->forceFill(['remember_token' => 'old'])->save();
        $this->actingAs($admin);

        $this->putJson("/api/users/{$admin->uuid}", ['first_name' => 'Ana'])->assertOk();
        $this->assertSame('old', $admin->fresh()->getRememberToken());
        $this->putJson("/api/users/{$admin->uuid}", ['password' => 'Another-secret-1'])->assertOk();
        $this->assertNotSame('old', $admin->fresh()->getRememberToken());
    }

    public function test_the_security_log_has_no_passwords(): void
    {
        $log = tempnam(sys_get_temp_dir(), 'log');
        config(['logging.channels.security' => ['driver' => 'single', 'path' => $log]]);
        $admin = User::factory()->admin()->create();

        $this->postJson('/api/auth/admin/login', ['user_id' => $admin->login_id, 'password' => 'My-secret-1']);
        $this->postJson('/api/auth/admin/login', ['user_id' => $admin->login_id, 'password' => 'Password-12345'])->assertOk();
        $this->putJson("/api/users/{$admin->uuid}", ['password' => 'Another-secret-1'])->assertOk();

        $text = file_get_contents($log);
        unlink($log);
        foreach (['Log in failed', 'Logged in', 'Account changed', $admin->uuid] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        foreach (['My-secret-1', 'Password-12345', 'Another-secret-1'] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
    }
}

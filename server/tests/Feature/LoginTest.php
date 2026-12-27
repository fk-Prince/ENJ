<?php

namespace Tests\Feature;

use App\Models\User;
use App\Service\AuthService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class LoginTest extends TestCase
{
    private function login(string $userId, string $password = 'Password-12345')
    {
        return $this->postJson('/api/auth/admin/login', ['user_id' => $userId, 'password' => $password]);
    }

    public function test_an_admin_logs_in_and_out(): void
    {
        $admin = User::factory()->admin()->create();

        $this->login(strtoupper($admin->login_id))->assertOk()->assertJsonPath('data.role', 'super_admin')->assertJsonMissingPath('data.password');
        $this->assertNotNull($admin->fresh()->last_login_at);
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.uuid', $admin->uuid);

        $this->postJson('/api/auth/logout')->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_wrong_details_and_turned_off_accounts_get_the_same_answer(): void
    {
        $admin = User::factory()->admin()->create();
        $off = User::factory()->admin()->create(['is_active' => false]);

        foreach ([[$admin->login_id, 'wrong'], ['nobody', 'Password-12345'], [$off->login_id, 'Password-12345']] as [$id, $password]) {
            $this->login($id, $password)->assertStatus(422)->assertJsonPath('message', 'The User ID or password is wrong.');
        }
        $this->assertGuest('web');
    }

    public function test_a_user_without_a_personels_row_cannot_use_the_admin_log_in(): void
    {
        User::factory()->student()->create(['login_id' => 'sneaky', 'password' => 'Password-12345']);

        $this->login('sneaky')->assertStatus(422);
    }

    public function test_guessing_is_stopped_after_five_tries(): void
    {
        $admin = User::factory()->admin()->create();
        for ($i = 0; $i < 5; $i++) {
            $this->login($admin->login_id, 'wrong')->assertStatus(422);
        }

        $this->login($admin->login_id)->assertStatus(429);
    }

    public function test_login_only_works_from_the_website(): void
    {
        $admin = User::factory()->admin()->create();

        $this->withHeader('Referer', 'https://evil.example/');
        $this->login($admin->login_id)->assertForbidden();
    }

    public function test_turning_an_account_off_ends_its_session(): void
    {
        $admin = User::factory()->admin()->create();
        $this->login($admin->login_id)->assertOk();
        $admin->update(['is_active' => false]);
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_a_password_someone_else_knows_has_to_be_changed(): void
    {
        User::factory()->teacher()->create(['login_id' => 'nora', 'password' => 'Delapena-1990', 'must_change_password' => true]);

        $this->login('nora', 'Delapena-1990')->assertOk()->assertJsonPath('data.must_change_password', true);
        $this->getJson('/api/announcements')->assertForbidden();
        $this->getJson('/api/auth/me')->assertOk();

        $choose = fn (string $password, ?string $again = null) => $this->putJson('/api/auth/password', ['password' => $password, 'password_confirmation' => $again ?? $password]);
        $choose('Delapena-1990')->assertJsonPath('errors.password.0', 'This is the password you have now. Choose a new one.');
        $choose('short.1')->assertJsonPath('errors.password.0', 'Use at least 12 characters.');
        $choose('My-own-secret-1', 'My-own-secret-2')->assertJsonPath('errors.password.0', 'The two passwords are not the same.');
        $choose('My-own-secret-1')->assertOk()->assertJsonPath('data.must_change_password', false);

        // Still logged in, and not a second time without the old password.
        $this->getJson('/api/announcements')->assertOk();
        $choose('Another-secret-1')->assertForbidden();
        $this->logOutHere();
        $this->login('nora', 'Delapena-1990')->assertStatus(422);
        $this->login('nora', 'My-own-secret-1')->assertOk();
    }

    public function test_an_account_without_a_password_answers_like_a_wrong_password(): void
    {
        User::factory()->teacher()->create(['login_id' => 'new', 'password' => null]);
        User::factory()->teacher()->create(['login_id' => 'old', 'password' => 'Password-12345']);

        foreach (['new', 'old', 'nobody'] as $userId) {
            $start = microtime(true);
            $this->login($userId, 'Wrong-password-1')->assertStatus(422)->assertJsonPath('message', 'The User ID or password is wrong.');
            // A little less, because timers on Windows are not exact.
            $this->assertGreaterThan(config('auth.timebox_duration') / 1_000_000 * 0.9, microtime(true) - $start);
        }
        $this->login('new', '')->assertStatus(422);
        $this->assertGuest('web');
    }

    private function logOutHere(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }

    public function test_password_reset(): void
    {
        Notification::fake();
        $this->withoutDefer();
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create();

        $answers = collect([$admin->email, $student->email, 'nobody@example.com'])
            ->map(fn ($email) => $this->postJson('/api/auth/forgot-password', ['email' => $email])->assertOk()->json());
        $this->assertCount(1, $answers->unique());
        Notification::assertNotSentTo($student, ResetPassword::class);

        $token = null;
        Notification::assertSentTo($admin, ResetPassword::class, function ($mail) use (&$token, $admin) {
            $token = $mail->token;

            return str_starts_with($mail->toMail($admin)->actionUrl, 'http://localhost:3000/reset-password?token=');
        });

        $data = ['token' => $token, 'email' => $admin->email, 'password' => 'New-password-1', 'password_confirmation' => 'New-password-1'];
        $this->postJson('/api/auth/reset-password', [...$data, 'token' => 'wrong'])->assertStatus(422);
        $this->postJson('/api/auth/reset-password', $data)->assertOk();
        $this->postJson('/api/auth/reset-password', $data)->assertStatus(422);
        $this->login($admin->login_id, 'New-password-1')->assertOk();
    }

    public function test_students_use_a_user_id_only_while_developing(): void
    {
        $student = User::factory()->student()->create(['login_id' => 'juan.delacruz', 'password' => 'Sample-pass-1']);
        // Not over the API: that also checks the CSRF token outside of tests.
        $logsIn = function (string $environment): bool {
            $this->app->detectEnvironment(fn () => $environment);
            auth()->guard('web')->logout();

            try {
                app(AuthService::class)->login('juan.delacruz', 'Sample-pass-1', false);
            } catch (ValidationException) {
                return false;
            }

            return true;
        };

        $this->assertFalse($logsIn('production'));
        $this->assertFalse($logsIn('testing'));
        $this->assertTrue($logsIn('local'));
        $student->forceFill(['is_active' => false])->save();
        $this->assertFalse($logsIn('local'));
    }
}

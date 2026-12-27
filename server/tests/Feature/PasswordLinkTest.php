<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use App\Notifications\ChoosePassword;
use App\Repository\UserRepository;
use App\Service\PasswordLinkService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use LogicException;
use Tests\TestCase;

class PasswordLinkTest extends TestCase
{
    /** A teacher who has never logged in. */
    private function newTeacher(array $data = []): User
    {
        return User::factory()->teacher()->create(['login_id' => 'nora', ...$data]);
    }

    private function linkFor(User $person): string
    {
        return app(PasswordLinkService::class)->create($person)['url'];
    }

    private function choose(string $url, array $more = [])
    {
        parse_str(parse_url($url, PHP_URL_QUERY), $query);

        return $this->postJson('/api/auth/reset-password', [...$query, 'password' => 'My-own-secret-1', 'password_confirmation' => 'My-own-secret-1', ...$more]);
    }

    private function login(string $userId, string $password)
    {
        return $this->postJson('/api/auth/admin/login', ['user_id' => $userId, 'password' => $password]);
    }

    private function useMicrosoft(): void
    {
        config([
            'elms.super_admins_use_microsoft' => true,
            'services.microsoft' => ['tenant' => 'enj-tenant', 'client_id' => 'client', 'client_secret' => 'secret'],
        ]);
    }

    public function test_the_link_works_once(): void
    {
        $this->freezeSecond();
        $teacher = $this->newTeacher();
        $link = app(PasswordLinkService::class)->create($teacher);

        $this->assertStringStartsWith('http://localhost:3000/reset-password?token=', $link['url']);
        $this->assertStringContainsString('&email='.urlencode($teacher->email), $link['url']);
        $this->assertTrue(now()->addDays(3)->equalTo($link['expires_at']));
        $this->assertFalse($link['emailed']);

        $this->login('nora', 'My-own-secret-1')->assertStatus(422);
        $this->choose($link['url'], ['password' => 'short.1', 'password_confirmation' => 'short.1'])->assertJsonValidationErrors('password');
        $this->choose($link['url'])->assertOk();
        $this->choose($link['url'], ['password' => 'Another-secret-1', 'password_confirmation' => 'Another-secret-1'])->assertStatus(422);
        $this->login('nora', 'My-own-secret-1')->assertOk()->assertJsonPath('data.must_change_password', false);
    }

    public function test_the_link_expires_after_three_days(): void
    {
        $teacher = $this->newTeacher();
        $url = $this->linkFor($teacher);
        $this->travel(73)->hours();
        $this->choose($url)->assertStatus(422);

        $url = $this->linkFor($teacher);
        $this->travel(71)->hours();
        $this->choose($url)->assertOk();
    }

    public function test_a_wrong_token_or_email_is_refused(): void
    {
        $teacher = $this->newTeacher();
        $other = $this->newTeacher(['login_id' => 'ben']);
        $url = $this->linkFor($teacher);
        $this->linkFor($other);

        $this->choose($url, ['token' => 'wrong'])->assertStatus(422);
        $this->choose($url, ['email' => $other->email])->assertStatus(422);
        $this->choose($url, ['email' => 'nobody@example.com'])->assertStatus(422);
        $this->assertNull($teacher->fresh()->password);
        $this->assertNull($other->fresh()->password);

        $teacher->update(['is_active' => false]);
        $this->choose($url)->assertStatus(422);
    }

    public function test_the_link_is_not_for_an_account_with_a_password(): void
    {
        $teacher = $this->newTeacher();
        $url = $this->linkFor($teacher);
        app(UserRepository::class)->changePassword($teacher, 'Password-12345');
        $this->choose($url)->assertStatus(422);

        // Even when such a token exists, it only lives as long as a normal reset link.
        $token = Password::broker('invites')->createToken($teacher);
        $this->travel(61)->minutes();
        $this->choose($url, ['token' => $token])->assertStatus(422);

        $this->expectException(LogicException::class);
        $this->linkFor($teacher);
    }

    public function test_forgot_password_leaves_the_first_link_alone(): void
    {
        Notification::fake();
        $this->withoutDefer();
        $teacher = $this->newTeacher();
        $admin = User::factory()->admin()->create();
        $url = $this->linkFor($teacher);
        $noLink = $this->newTeacher(['login_id' => 'ben']);

        $answers = collect([$teacher, $noLink, $admin])->map(fn (User $person) => $this->postJson('/api/auth/forgot-password', ['email' => $person->email])->assertOk()->json());
        $this->assertCount(1, $answers->unique());
        Notification::assertNotSentTo([$teacher, $noLink], ResetPassword::class);
        Notification::assertSentTo($admin, ResetPassword::class);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $noLink->email]);
        $this->choose($url)->assertOk();
    }

    public function test_a_new_link_ends_the_old_link_password_and_sessions(): void
    {
        $teacher = $this->newTeacher(['password' => 'Password-12345']);
        $teacher->forceFill(['remember_token' => 'old', 'must_change_password' => true])->save();
        DB::table('sessions')->insert(['id' => 'phone', 'user_id' => $teacher->id, 'payload' => '', 'last_activity' => now()->timestamp]);
        $reset = Password::broker('users')->createToken($teacher);
        $this->actingAs(User::factory()->admin()->create());

        $new = fn () => $this->postJson("/api/users/{$teacher->uuid}/password-link")->assertOk()
            ->assertJsonStructure(['password_link' => ['url', 'expires_at', 'emailed']])->json('password_link.url');
        $first = $new();
        $this->assertNull($teacher->fresh()->password);
        $this->assertFalse($teacher->fresh()->must_change_password);
        $this->assertNotSame('old', $teacher->fresh()->getRememberToken());
        $this->assertDatabaseMissing('sessions', ['id' => 'phone']);

        $second = $new();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->login('nora', 'Password-12345')->assertStatus(422);
        $this->choose($second, ['token' => $reset])->assertStatus(422);
        $this->choose($first)->assertStatus(422);
        $this->choose($second)->assertOk();
    }

    public function test_who_may_make_a_link(): void
    {
        $near = School::create($this->schoolData('NEAR'));
        $far = School::create($this->schoolData('FAR'));
        $mine = User::factory()->teacher()->inSchool($near)->create(['login_id' => 'mine']);
        $theirs = User::factory()->teacher()->inSchool($far)->create(['login_id' => 'theirs']);
        $admin = User::factory()->admin('school_admin')->inSchool($near)->create();
        $colleague = User::factory()->admin('school_admin')->inSchool($near)->create();
        $student = User::factory()->student()->inSchool($near)->create();
        $link = fn (User $person) => $this->postJson("/api/users/{$person->uuid}/password-link");

        $link($mine)->assertUnauthorized();

        $this->actingAs($admin);
        $link($mine)->assertOk();
        foreach ([$theirs, $colleague, $admin, User::factory()->admin()->create()] as $person) {
            $link($person)->assertForbidden();
        }

        foreach ([$mine, $student, User::factory()->admin('school_registrar')->inSchool($near)->create()] as $person) {
            $this->actingAs($person);
            $link($theirs)->assertForbidden();
            $link($mine)->assertForbidden();
        }
        $this->assertNotNull($colleague->fresh()->password);
    }

    public function test_who_can_get_a_link(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $link = fn (User $person) => $this->postJson("/api/users/{$person->uuid}/password-link");

        $link($admin)->assertStatus(422)->assertJsonPath('message', "You can't make a link for your own account. Log out and use Forgot password.");
        $this->assertNotNull($admin->fresh()->password);
        $link(User::factory()->student()->create(['login_id' => 'juan']))->assertStatus(422);
        $link(User::factory()->create())->assertStatus(422);
        $link(User::factory()->teacher()->create())->assertStatus(422);
        $link($this->newTeacher(['is_active' => false]))->assertStatus(422);
        $link(User::factory()->admin('school_registrar')->create())->assertOk();
        $link(User::factory()->admin()->create())->assertOk();
    }

    public function test_the_link_is_emailed_when_there_is_a_real_mailer(): void
    {
        Notification::fake();
        $this->withoutDefer();
        $teacher = $this->newTeacher();
        $this->assertFalse(app(PasswordLinkService::class)->create($teacher)['emailed']);
        config(['mail.default' => 'log']);
        $this->assertFalse(app(PasswordLinkService::class)->create($teacher)['emailed']);
        Notification::assertNothingSent();

        config(['mail.default' => 'smtp']);
        $link = app(PasswordLinkService::class)->create($teacher);
        $this->assertTrue($link['emailed']);
        Notification::assertSentTo($teacher, ChoosePassword::class, function (ChoosePassword $notification) use ($teacher, $link) {
            $mail = $notification->toMail($teacher);
            $text = $mail->render()->toHtml();

            return $mail->actionUrl === $link['url'] && str_contains($text, 'nora') && str_contains($text, 'ENJ Universal Skills Development Institute');
        });
    }

    public function test_a_failing_mail_does_not_break_the_answer(): void
    {
        // Nothing listens on this port.
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.timeout' => 3]);
        $teacher = $this->newTeacher();
        $this->actingAs(User::factory()->admin()->create());

        $url = $this->postJson("/api/users/{$teacher->uuid}/password-link")->assertOk()->assertJsonPath('password_link.emailed', true)->json('password_link.url');
        $this->choose($url)->assertOk();
    }

    public function test_the_security_log_has_no_link(): void
    {
        $log = tempnam(sys_get_temp_dir(), 'log');
        config(['logging.channels.security' => ['driver' => 'single', 'path' => $log]]);
        $teacher = $this->newTeacher();
        $this->actingAs(User::factory()->admin()->create());
        $url = $this->postJson("/api/users/{$teacher->uuid}/password-link")->assertOk()->json('password_link.url');
        $this->choose($url)->assertOk();

        $text = file_get_contents($log);
        unlink($log);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        foreach (['New password link', 'First password chosen', $teacher->uuid] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        foreach ([$query['token'], 'reset-password', 'My-own-secret-1'] as $secret) {
            $this->assertStringNotContainsString($secret, $text);
        }
    }

    public function test_super_admins_who_log_in_with_microsoft_get_no_links(): void
    {
        Notification::fake();
        $this->withoutDefer();
        $new = User::factory()->admin()->create(['password' => null]);
        $old = User::factory()->admin()->create();
        $url = $this->linkFor($new);
        $reset = Password::broker('users')->createToken($old);
        $this->useMicrosoft();

        $this->choose($url)->assertStatus(422);
        $this->choose($url, ['token' => $reset, 'email' => $old->email])->assertStatus(422);
        $this->postJson('/api/auth/forgot-password', ['email' => $old->email])->assertOk();
        Notification::assertNothingSent();
        $this->assertNull(app(PasswordLinkService::class)->create($new));

        $this->actingAs($old)->postJson("/api/users/{$new->uuid}/password-link")->assertStatus(422)
            ->assertJsonPath('message', 'Administrators log in with Microsoft, so they need no password.');
        // Everyone else keeps their password.
        $this->postJson("/api/users/{$this->newTeacher()->uuid}/password-link")->assertOk();
    }

    public function test_old_ways_in_end_with_a_new_role(): void
    {
        $superAdmin = User::factory()->admin()->create();
        $teacher = $this->newTeacher();
        $link = $this->linkFor($teacher);
        $change = ['role' => 'super_admin', 'phone' => '0977 117 1913'];

        // A link from before the promotion.
        $this->actingAs($superAdmin)->putJson("/api/users/{$teacher->uuid}", $change)->assertOk()->assertJsonPath('data.role', 'super_admin');
        $this->app['auth']->forgetGuards();
        $this->choose($link)->assertStatus(422);

        // A password and a Microsoft account from before it.
        $other = $this->newTeacher(['login_id' => 'olga', 'password' => 'My-own-secret-1']);
        $other->forceFill(['microsoft_id' => 'ms-olga'])->save();
        $this->actingAs($superAdmin)->putJson("/api/users/{$other->uuid}", $change)->assertOk()->assertJsonPath('data.has_password', false);
        $this->assertNull($other->fresh()->microsoft_id);
        $this->app['auth']->forgetGuards();
        $this->login('olga', 'My-own-secret-1')->assertStatus(422);
    }

    public function test_old_ways_in_end_with_a_new_email_or_when_turned_off(): void
    {
        $superAdmin = User::factory()->admin()->create();
        $teacher = $this->newTeacher();
        $teacher->forceFill(['microsoft_id' => 'ms-colleague'])->save();
        $this->actingAs($superAdmin)->putJson("/api/users/{$teacher->uuid}", ['email' => 'right@enj.example'])->assertOk();
        $this->assertNull($teacher->fresh()->microsoft_id);

        $link = $this->linkFor($teacher->fresh());
        DB::table('sessions')->insert(['id' => 'old', 'user_id' => $teacher->id, 'payload' => '', 'last_activity' => time()]);
        $this->putJson("/api/users/{$teacher->uuid}", ['is_active' => false])->assertOk();
        $this->assertDatabaseMissing('sessions', ['user_id' => $teacher->id]);
        $this->putJson("/api/users/{$teacher->uuid}", ['is_active' => true])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->choose($link)->assertStatus(422);
    }
}

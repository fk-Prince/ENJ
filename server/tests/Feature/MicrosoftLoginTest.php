<?php

namespace Tests\Feature;

use App\Models\User;
use App\Repository\UserRepository;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MicrosoftLoginTest extends TestCase
{
    private function setUpMicrosoft(string $email = 'juan@enj.example', string $id = 'ms-1'): string
    {
        config(['services.microsoft' => ['tenant' => 'enj-tenant', 'client_id' => 'client', 'client_secret' => 'secret']]);
        Http::preventStrayRequests();
        Http::fake([
            'login.microsoftonline.com/enj-tenant/*' => Http::response(['access_token' => 'token']),
            'graph.microsoft.com/*' => Http::response(['id' => $id, 'userPrincipalName' => $email]),
        ]);

        $url = $this->postJson('/api/auth/microsoft/url')->assertOk()->json('url');
        $this->assertStringStartsWith('https://login.microsoftonline.com/enj-tenant/oauth2/v2.0/authorize?', $url);
        parse_str(parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame('S256', $query['code_challenge_method']);

        return $query['state'];
    }

    private function comeBack(string $state)
    {
        return $this->get('/auth/microsoft/callback?'.http_build_query(['code' => 'code', 'state' => $state]));
    }

    public function test_it_says_so_when_it_is_not_set_up(): void
    {
        $this->postJson('/api/auth/microsoft/url')->assertStatus(503);

        // "common" would let accounts of any company in.
        config(['services.microsoft' => ['tenant' => 'common', 'client_id' => 'client', 'client_secret' => 'secret']]);
        $this->postJson('/api/auth/microsoft/url')->assertStatus(503);
    }

    public function test_a_registered_student_logs_in(): void
    {
        $student = User::factory()->student()->create(['email' => 'Juan@enj.example']);

        $this->comeBack($this->setUpMicrosoft('JUAN@enj.example'))->assertRedirect('http://localhost:3000/');
        $this->assertAuthenticatedAs($student, 'web');
        $this->assertSame('ms-1', $student->fresh()->microsoft_id);
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.role', 'student');
    }

    public function test_it_replaces_someone_who_was_still_logged_in(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->student()->create(['email' => 'juan@enj.example']);
        $this->postJson('/api/auth/admin/login', ['user_id' => $admin->login_id, 'password' => 'Password-12345'])->assertOk();

        $this->comeBack($this->setUpMicrosoft());
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('data.uuid', $student->uuid);
    }

    public function test_strangers_admins_and_turned_off_accounts_are_refused(): void
    {
        $refused = 'http://localhost:3000/?login_error=not_registered';
        $this->comeBack($this->setUpMicrosoft('stranger@enj.example'))->assertRedirect($refused);

        User::factory()->admin()->create(['email' => 'admin@enj.example']);
        User::factory()->student()->create(['email' => 'off@enj.example', 'is_active' => false]);
        // This email already belongs to another Microsoft account.
        User::factory()->student()->create(['email' => 'taken@enj.example'])->forceFill(['microsoft_id' => 'other'])->save();

        foreach (['admin@enj.example', 'off@enj.example', 'taken@enj.example'] as $email) {
            $this->app->forgetInstance(Factory::class);
            Http::clearResolvedInstances();
            $this->comeBack($this->setUpMicrosoft($email))->assertRedirect($refused);
        }
        $this->assertGuest('web');
    }

    /** Until their own account is made, the email of a new student can be someone else's in Microsoft. */
    public function test_nobody_gets_in_with_an_email_that_waits_for_its_account(): void
    {
        $student = User::factory()->student()->create(['email' => 'juan@enj.example']);
        app(UserRepository::class)->awaitMicrosoft($student, 'juan@enj.example', 'Abcd-1234-efgh');
        $this->comeBack($this->setUpMicrosoft())->assertRedirect('http://localhost:3000/?login_error=not_registered');
        $this->assertGuest('web');

        app(UserRepository::class)->finishMicrosoft($student, 'ms-1');
        $this->comeBack($this->setUpMicrosoft('new.name@enj.example'))->assertRedirect('http://localhost:3000/');
        $this->assertAuthenticatedAs($student, 'web');
    }

    public function test_a_log_in_that_did_not_start_here_is_refused(): void
    {
        User::factory()->student()->create(['email' => 'juan@enj.example']);
        $failed = 'http://localhost:3000/?login_error=failed';

        $this->comeBack('made-up')->assertRedirect($failed);
        $state = $this->setUpMicrosoft();
        $this->comeBack('made-up')->assertRedirect($failed);
        $this->comeBack($state)->assertRedirect($failed);
        $this->assertGuest('web');
    }

    /** Switch on or off, and Microsoft set up or not. */
    public function test_when_super_admins_use_microsoft(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'boss@enj.example', 'login_id' => 'boss']);
        $login = fn (string $password) => $this->postJson('/api/auth/admin/login', ['user_id' => 'boss', 'password' => $password]);
        $logOut = function () {
            $this->flushSession();
            $this->app['auth']->forgetGuards();
        };
        $refused = 'http://localhost:3000/?login_error=not_registered';

        // Not set up: the password works with the switch off and on.
        foreach ([false, true] as $switch) {
            config(['elms.super_admins_use_microsoft' => $switch]);
            $login('Password-12345')->assertOk();
            $logOut();
        }

        // Set up, switch off: only the password.
        config(['elms.super_admins_use_microsoft' => false]);
        $this->comeBack($this->setUpMicrosoft('boss@enj.example'))->assertRedirect($refused);
        $login('Password-12345')->assertOk();
        $logOut();

        // Set up, switch on: only Microsoft. Someone who guesses hears nothing new.
        config(['elms.super_admins_use_microsoft' => true]);
        $login('wrong')->assertStatus(422)->assertJsonPath('message', 'The User ID or password is wrong.');
        $login('Password-12345')->assertStatus(422)->assertJsonPath('message', 'Log in with Microsoft instead.');
        $this->assertGuest('web');
        $this->comeBack($this->setUpMicrosoft('boss@enj.example'))->assertRedirect('http://localhost:3000/');
        $this->assertAuthenticatedAs($admin, 'web');
        $this->assertSame('ms-1', $admin->fresh()->microsoft_id);
    }

    public function test_the_rest_of_the_office_keeps_the_password(): void
    {
        config(['elms.super_admins_use_microsoft' => true]);
        User::factory()->admin('school_admin')->create(['email' => 'office@enj.example', 'login_id' => 'office']);

        $this->comeBack($this->setUpMicrosoft('office@enj.example'))->assertRedirect('http://localhost:3000/?login_error=not_registered');
        $this->postJson('/api/auth/admin/login', ['user_id' => 'office', 'password' => 'Password-12345'])->assertOk();
    }
}

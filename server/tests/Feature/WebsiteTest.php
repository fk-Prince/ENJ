<?php

namespace Tests\Feature;

use App\Enums\Website;
use App\Models\User;
use App\Service\AuthService;
use App\Service\PasswordLinkService;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Tests\TestCase;

/** The eLMS and the student portal, each on its own domain with the same API behind it. */
class WebsiteTest extends TestCase
{
    private const ELMS = 'https://enj-elms.com';

    private const PORTAL = 'https://enj-portal.com';

    private const NOT_STUDENT = 'This website is only for students. Log in on the eLMS instead: '.self::ELMS;

    /** Reads the config files again, as if this was in .env. */
    private function websites(string $elms = self::ELMS, string $portal = self::PORTAL): void
    {
        [$server, $env] = [$_SERVER, $_ENV];
        foreach (['FRONTEND_URL' => $elms, 'PORTAL_URL' => $portal] as $name => $value) {
            $_SERVER[$name] = $_ENV[$name] = $value;
        }
        foreach (['elms', 'cors', 'sanctum'] as $file) {
            config([$file => require config_path("{$file}.php")]);
        }
        [$_SERVER, $_ENV] = [$server, $env];
    }

    /** As the browser does it: the page and the API are on the same domain. */
    private function login(string $website, string $userId, string $password = 'Password-12345')
    {
        return $this->postJson("{$website}/api/auth/admin/login", ['user_id' => $userId, 'password' => $password], ['Origin' => $website, 'Referer' => "{$website}/"]);
    }

    /** @return array<string, string> What the address of the Microsoft page has in it. */
    private function startMicrosoft(string $host, array $headers, string $email = 'juan@enj.example'): array
    {
        config(['services.microsoft' => ['tenant' => 'enj-tenant', 'client_id' => 'client', 'client_secret' => 'secret']]);
        Http::preventStrayRequests();
        Http::fake([
            'login.microsoftonline.com/enj-tenant/*' => Http::response(['access_token' => 'token']),
            'graph.microsoft.com/*' => Http::response(['id' => "ms-{$email}", 'userPrincipalName' => $email]),
        ]);
        parse_str(parse_url($this->postJson("{$host}/api/auth/microsoft/url", [], $headers)->assertOk()->json('url'), PHP_URL_QUERY), $query);

        return $query;
    }

    private function comeBack(string $host, array $query)
    {
        return $this->get("{$host}/auth/microsoft/callback?".http_build_query($query));
    }

    private function logOutHere(): void
    {
        $this->flushSession();
        $this->app['auth']->forgetGuards();
    }

    private function allowedOrigin(string $origin): ?string
    {
        return $this->getJson('/api/auth/me', ['Origin' => $origin])->headers->get('Access-Control-Allow-Origin');
    }

    private function isStateful(string $page): bool
    {
        return EnsureFrontendRequestsAreStateful::fromFrontend(request()->create('/', server: ['HTTP_REFERER' => $page]));
    }

    public function test_with_one_website_nothing_changes(): void
    {
        $this->websites('http://localhost:3000', '');

        $this->assertNull(config('elms.portal_url'));
        $this->assertSame(['http://localhost:3000'], config('cors.allowed_origins'));
        $this->assertSame(1, collect(config('sanctum.stateful'))->filter(fn (string $host) => $host === 'localhost:3000')->count());
        $this->assertNotContains('', config('sanctum.stateful'));
        $this->get('/')->assertRedirect('http://localhost:3000');
        $this->get(self::PORTAL)->assertRedirect('http://localhost:3000');

        $admin = User::factory()->admin()->create();
        $this->login('http://localhost:3000', $admin->login_id)->assertOk();
        $this->login(self::PORTAL, $admin->login_id)->assertForbidden();
        // Without any address at all it is the eLMS too.
        $this->assertSame(Website::Elms, Website::ofPage(request()->create('/')));
    }

    public function test_both_websites_may_use_the_api_and_a_stranger_may_not(): void
    {
        $this->websites(self::ELMS.'/', self::PORTAL.'/');

        $this->assertSame(self::ELMS, $this->allowedOrigin(self::ELMS));
        $this->assertSame(self::PORTAL, $this->allowedOrigin(self::PORTAL));
        $this->assertTrue($this->isStateful(self::ELMS.'/courses'));
        $this->assertTrue($this->isStateful(self::PORTAL.'/grades'));
        foreach (['https://evil.example', self::PORTAL.'.evil.example', 'https://evil.example/'.self::PORTAL] as $stranger) {
            $this->assertNull($this->allowedOrigin($stranger));
            $this->assertFalse($this->isStateful($stranger));
        }

        $this->websites('http://localhost:3000', 'http://enj-portal.localhost:3000');
        $this->assertTrue($this->isStateful('http://enj-portal.localhost:3000/'));
        $this->assertFalse($this->isStateful('http://enj-portal.localhost:4000/'));
    }

    public function test_the_api_answers_to_the_domains_of_both_websites(): void
    {
        $this->websites();
        config(['app.url' => self::ELMS]);

        $trusted = fn (string $host) => collect(app(TrustHosts::class)->hosts())->contains(fn (string $pattern) => preg_match("{{$pattern}}i", $host) === 1);
        $this->assertTrue($trusted('enj-elms.com'));
        $this->assertTrue($trusted('enj-portal.com'));
        $this->assertFalse($trusted('evil.enj-portal.com'));
        $this->assertFalse($trusted('enj-portal.com.evil.example'));

        $this->get(self::ELMS)->assertRedirect(self::ELMS);
        $this->get(self::PORTAL)->assertRedirect(self::PORTAL);
    }

    public function test_only_our_own_proxy_may_tell_the_address(): void
    {
        $this->websites();
        $page = ['Origin' => self::PORTAL];
        $told = [...$page, 'X-Forwarded-Host' => 'enj-portal.com', 'X-Forwarded-Proto' => 'https'];
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1']);

        config(['trustedproxy.proxies' => null]);
        $this->assertSame('http://localhost/auth/microsoft/callback', $this->startMicrosoft('http://localhost', $told)['redirect_uri']);
        config(['trustedproxy.proxies' => '10.0.0.2']);
        $this->assertSame('http://localhost/auth/microsoft/callback', $this->startMicrosoft('http://localhost', $told)['redirect_uri']);
        config(['trustedproxy.proxies' => '10.0.0.2, 10.0.0.1']);
        $this->assertSame(self::PORTAL.'/auth/microsoft/callback', $this->startMicrosoft('http://localhost', $told)['redirect_uri']);
        // Also when the proxy only passes on the host itself.
        $this->assertSame(self::PORTAL.'/auth/microsoft/callback', $this->startMicrosoft('http://enj-portal.com', [...$page, 'X-Forwarded-Proto' => 'https'])['redirect_uri']);
    }

    public function test_microsoft_goes_back_to_the_website_it_started_on(): void
    {
        $this->websites();
        $student = User::factory()->student()->create(['email' => 'juan@enj.example']);

        foreach ([self::ELMS, self::PORTAL] as $website) {
            $query = $this->startMicrosoft($website, ['Origin' => $website, 'Referer' => "{$website}/"]);
            $this->assertSame("{$website}/auth/microsoft/callback", $query['redirect_uri']);
            $this->comeBack($website, ['code' => 'code', 'state' => $query['state']])->assertRedirect("{$website}/");
            $this->assertAuthenticatedAs($student, 'web');
            // The second step has to name the same address.
            Http::assertSent(fn (Request $request) => ($request->data()['redirect_uri'] ?? null) === $query['redirect_uri']);
            $this->logOutHere();

            $this->startMicrosoft($website, ['Origin' => $website]);
            $this->comeBack($website, ['error' => 'access_denied'])->assertRedirect("{$website}/?login_error=cancelled");
            $this->comeBack($website, ['code' => 'code', 'state' => 'made-up'])->assertRedirect("{$website}/?login_error=failed");
            // Nothing is remembered anymore, so the domain decides.
            $this->comeBack($website, ['code' => 'code', 'state' => 'made-up'])->assertRedirect("{$website}/?login_error=failed");
        }
    }

    public function test_microsoft_never_goes_to_a_strange_website(): void
    {
        $this->websites();
        User::factory()->student()->create(['email' => 'juan@enj.example']);

        foreach (['https://evil.example', self::PORTAL.'.evil.example', self::PORTAL.'@evil.example', 'http://enj-portal.com', 'null'] as $forged) {
            $query = $this->startMicrosoft(self::ELMS, ['Origin' => $forged, 'Referer' => self::PORTAL.'/']);
            $this->comeBack(self::ELMS, ['code' => 'code', 'state' => $query['state']])->assertRedirect(self::ELMS.'/');
            $this->logOutHere();
        }
    }

    public function test_microsoft_refuses_others_than_students_on_the_portal(): void
    {
        $this->websites();
        User::factory()->teacher()->create(['email' => 'juan@enj.example']);
        $logIn = function (string $website) {
            $query = $this->startMicrosoft($website, ['Origin' => $website, 'Referer' => "{$website}/"]);

            return $this->comeBack($website, ['code' => 'code', 'state' => $query['state']]);
        };

        $logIn(self::PORTAL)->assertRedirect(self::PORTAL.'/?login_error=not_student');
        $this->assertGuest('web');
        $logIn(self::ELMS)->assertRedirect(self::ELMS.'/');
        $this->assertAuthenticated('web');
    }

    public function test_a_password_of_staff_only_works_on_the_elms(): void
    {
        $this->websites();
        $admin = User::factory()->admin()->create();

        // Someone who guesses hears the same on both, also about accounts that don't exist.
        foreach ([[self::PORTAL, $admin->login_id], [self::PORTAL, 'nobody'], [self::ELMS, $admin->login_id]] as [$website, $userId]) {
            $this->login($website, $userId, 'wrong')->assertStatus(422)->assertJsonPath('errors.user_id.0', 'The User ID or password is wrong.');
        }
        $this->login(self::PORTAL, $admin->login_id)->assertStatus(422)->assertJsonPath('errors.user_id.0', self::NOT_STUDENT);
        $this->assertGuest('web');
        $this->login(self::ELMS, $admin->login_id)->assertOk();
    }

    public function test_the_tries_on_both_websites_count_together(): void
    {
        $this->websites();
        $admin = User::factory()->admin()->create();

        foreach ([self::PORTAL, self::ELMS, self::PORTAL, self::ELMS] as $website) {
            $this->login($website, $admin->login_id, 'wrong')->assertStatus(422);
        }
        // Being refused as someone who isn't a student is a try too.
        $this->login(self::PORTAL, $admin->login_id)->assertJsonPath('errors.user_id.0', self::NOT_STUDENT);
        $this->login(self::PORTAL, $admin->login_id)->assertStatus(429);
        $this->login(self::ELMS, $admin->login_id)->assertStatus(429);
    }

    public function test_while_developing_a_student_uses_a_user_id_on_both(): void
    {
        $this->websites();
        $student = User::factory()->student()->create(['login_id' => 'juan', 'password' => 'Sample-pass-1']);
        // Not over the API: that also checks the CSRF token outside of tests.
        $this->app->detectEnvironment(fn () => 'local');

        foreach (Website::cases() as $website) {
            app(AuthService::class)->login('juan', 'Sample-pass-1', false, $website);
            $this->assertAuthenticatedAs($student, 'web');
            auth()->guard('web')->logout();
        }
    }

    public function test_password_links_stay_on_the_elms(): void
    {
        $this->websites();

        $this->assertStringStartsWith(self::ELMS.'/reset-password?', PasswordLinkService::url(User::factory()->admin()->create(), 'token'));
    }
}

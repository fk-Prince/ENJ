<?php

namespace App\Service;

use App\Enums\Website;
use App\Guard\LoginGuard;
use App\Models\User;
use App\Repository\UserRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** Log in with the school's Microsoft Entra ID (authorization code flow with PKCE). */
class MicrosoftLoginService
{
    private const SESSION_KEY = 'microsoft_login';

    /** These accept accounts from any company, so they would let strangers in. */
    private const SHARED_TENANTS = ['common', 'organizations', 'consumers'];

    public function __construct(private UserRepository $userRepository) {}

    public function isSetUp(): bool
    {
        return filled(config('services.microsoft.tenant'))
            && ! in_array(strtolower(config('services.microsoft.tenant')), self::SHARED_TENANTS, true)
            && filled(config('services.microsoft.client_id'))
            && filled(config('services.microsoft.client_secret'));
    }

    /** Address of the Microsoft page the browser should open. */
    public function url(Request $request): string
    {
        $state = Str::random(40);
        $verifier = Str::random(96);
        // On the domain the browser is on now, because that one has its session.
        $callback = route('microsoft.callback');
        $website = Website::ofPage($request)->value;
        $request->session()->put(self::SESSION_KEY, compact('state', 'verifier', 'callback', 'website'));

        return $this->endpoint('authorize').'?'.http_build_query([
            'client_id' => config('services.microsoft.client_id'),
            'response_type' => 'code',
            'response_mode' => 'query',
            'redirect_uri' => $callback,
            'scope' => 'openid profile email User.Read',
            'prompt' => 'select_account',
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]);
    }

    /** The website to go back to. Ask this before userFrom(), which forgets it. */
    public function startedOn(Request $request): Website
    {
        return Website::tryFrom((string) $request->session()->get(self::SESSION_KEY.'.website')) ?? Website::ofHost($request);
    }

    /** The active user this Microsoft account belongs to, or null if the school didn't register it. */
    public function userFrom(Request $request): ?User
    {
        $login = $request->session()->pull(self::SESSION_KEY);

        if (! $login || ! hash_equals($login['state'], (string) $request->query('state')) || ! $request->filled('code')) {
            throw new RuntimeException('The Microsoft log in expired or did not start on this website.');
        }

        $token = Http::asForm()->timeout(15)->post($this->endpoint('token'), [
            'client_id' => config('services.microsoft.client_id'),
            'client_secret' => config('services.microsoft.client_secret'),
            'grant_type' => 'authorization_code',
            'code' => $request->query('code'),
            // Microsoft wants exactly the same one as in url().
            'redirect_uri' => $login['callback'],
            'code_verifier' => $login['verifier'],
        ])->throw()->json('access_token');

        $account = Http::withToken($token)->timeout(15)
            ->get('https://graph.microsoft.com/v1.0/me', ['$select' => 'id,userPrincipalName'])
            ->throw()->json();

        if (empty($account['id']) || empty($account['userPrincipalName'])) {
            throw new RuntimeException('Microsoft did not send the account details.');
        }

        // First log in: match the school email, then remember the permanent Microsoft id. While the account of a student
        // still has to be made, their email can belong to someone else in Microsoft.
        $user = User::where('microsoft_id', $account['id'])->first()
            ?? User::whereNull('microsoft_id')->where('email', mb_strtolower($account['userPrincipalName']))
                ->whereDoesntHave('student', fn (Builder $student) => $student->whereNotNull('microsoft_password'))->first();

        if (! $user?->is_active || ! LoginGuard::canUseMicrosoft($user)) {
            return null;
        }

        $this->userRepository->linkMicrosoft($user, $account['id']);

        return $user;
    }

    private function endpoint(string $name): string
    {
        return 'https://login.microsoftonline.com/'.config('services.microsoft.tenant')."/oauth2/v2.0/{$name}";
    }
}

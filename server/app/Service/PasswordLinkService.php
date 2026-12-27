<?php

namespace App\Service;

use App\Guard\LoginGuard;
use App\Models\User;
use App\Notifications\ChoosePassword;
use App\Repository\UserRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use LogicException;

/** The link with which staff choose their first password. It works once, and only while they have none. */
class PasswordLinkService
{
    public function __construct(private UserRepository $userRepository, private SecurityLogService $securityLogService) {}

    /**
     * An earlier link stops working.
     *
     * @return array{url: string, expires_at: string, emailed: bool}|null Nothing for someone who doesn't log in with a password.
     */
    public function create(User $person): ?array
    {
        if (! $person->personel || ! $person->login_id || ! LoginGuard::canUsePassword($person)) {
            return null;
        }
        if ($person->password !== null) {
            throw new LogicException('Someone who already has a password needs renew(), which clears it first.');
        }

        $url = self::url($person, Password::broker('invites')->createToken($person));
        $emailed = $person->is_active && $this->canSendMail();
        if ($emailed) {
            // After the response. A mail that fails is only reported, the link is on the screen too.
            defer(fn () => rescue(fn () => $person->notify(new ChoosePassword($url))));
        }

        return [
            'url' => $url,
            'expires_at' => now()->addMinutes(config('auth.passwords.invites.expire'))->toIso8601String(),
            'emailed' => $emailed,
        ];
    }

    /**
     * For someone who lost their link or password. The old password and every log in end right away.
     *
     * @return array{url: string, expires_at: string, emailed: bool}
     */
    public function renew(User $person, User $by): array
    {
        abort_if($person->is($by), 422, "You can't make a link for your own account. Log out and use Forgot password.");
        abort_unless($person->personel && $person->login_id, 422, 'Only staff with a User ID have a password. Give this person a User ID first.');
        abort_unless($person->is_active, 422, 'This account is turned off. Turn it on first.');
        abort_unless(LoginGuard::canUsePassword($person), 422, 'Administrators log in with Microsoft, so they need no password.');

        // Together, so an older reset link can never be left behind for an account without a password.
        $link = DB::transaction(function () use ($person) {
            $this->userRepository->clearPassword($person);

            return $this->create($person);
        });
        $this->securityLogService->record('New password link', $person);

        return $link;
    }

    /** The page of the website where someone chooses a password, also for "Forgot password". The User ID is only to show, and for password managers. */
    public static function url(User $person, string $token): string
    {
        return config('elms.frontend_url').'/reset-password?'.http_build_query(['token' => $token, 'email' => $person->email, 'user' => $person->login_id]);
    }

    /** "log" and "array" don't send anything. */
    private function canSendMail(): bool
    {
        $transport = config('mail.mailers.'.config('mail.default').'.transport');

        return ! in_array($transport, [null, 'log', 'array'], true);
    }
}

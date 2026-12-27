<?php

namespace App\Service;

use App\Enums\UserRole;
use App\Enums\Website;
use App\Guard\LoginGuard;
use App\Models\User;
use App\Repository\UserRepository;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

/** The "Admin log in" for teachers and admins who have a User ID. */
class AuthService
{
    public function __construct(private UserRepository $userRepository, private SecurityLogService $securityLogService) {}

    public function login(string $userId, string $password, bool $remember, Website $website = Website::Elms): void
    {
        $refusal = null;
        $accepted = Auth::guard('web')->attemptWhen([
            'login_id' => mb_strtolower(trim($userId)),
            'password' => $password,
            // Students log in with Microsoft. Only while developing, everyone with a User ID can use this form.
            app()->isLocal() ? fn ($query) => $query->where('is_active', true) : $this->activeStaff(),
        ], function (User $user) use ($website, &$refusal) {
            $refusal = match (true) {
                ! LoginGuard::canUseWebsite($user, $website) => 'This website is only for students. Log in on the eLMS instead: '.Website::Elms->url(),
                ! LoginGuard::canUsePassword($user) => 'Log in with Microsoft instead.',
                default => null,
            };

            return $refusal === null;
        }, $remember);

        // Only someone who knows the password gets to hear this.
        if ($refusal) {
            throw ValidationException::withMessages(['user_id' => $refusal]);
        }
        if (! $accepted) {
            throw ValidationException::withMessages(['user_id' => 'The User ID or password is wrong.']);
        }
    }

    public function chooseOwnPassword(User $user, string $password): void
    {
        if (Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['password' => 'This is the password you have now. Choose a new one.']);
        }
        $this->userRepository->changePassword($user, $password);
        $this->securityLogService->record('Own password chosen', $user);
    }

    public function sendResetLink(string $email): void
    {
        // Sent after the response, so neither the answer nor its speed shows whether the account exists.
        // Someone without a password keeps the link they got from an admin.
        defer(fn () => Password::broker('users')->sendResetLink([
            'email' => mb_strtolower($email), $this->staffWithPassword(), fn ($query) => $query->whereNotNull('password'),
        ]));
    }

    /** With an emailed reset link, or the first link from an admin. Also ends every other session of this account. */
    public function resetPassword(array $input): void
    {
        $account = ['email' => mb_strtolower($input['email']), $this->staffWithPassword()];
        $status = DB::transaction(function () use ($input, $account) {
            // Locked, so a link that is used twice at the same moment still works once.
            $user = User::where('email', $account['email'])->lockForUpdate()->first();
            $isFirst = $user && $user->password === null;

            return Password::broker($isFirst ? 'invites' : 'users')->reset(
                [...$input, ...$account],
                function (User $user, string $password) use ($isFirst) {
                    $this->userRepository->changePassword($user, $password);
                    $this->securityLogService->record($isFirst ? 'First password chosen' : 'Password reset', $user);
                },
            );
        });

        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages(['email' => 'This reset link is wrong or expired. Please ask for a new one.']);
        }
    }

    /** Without super admins who log in with Microsoft. */
    private function staffWithPassword(): Closure
    {
        return fn ($query) => $query->tap($this->activeStaff())->when(LoginGuard::superAdminsUseMicrosoft(),
            fn ($staff) => $staff->whereDoesntHave('personel', fn ($personel) => $personel->where('role', UserRole::SuperAdmin)));
    }

    private function activeStaff(): Closure
    {
        return fn ($query) => $query->where('is_active', true)->whereNotNull('login_id')->has('personel');
    }
}

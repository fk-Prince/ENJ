<?php

namespace App\Providers;

use App\Contracts\ImageStorage;
use App\Models\User;
use App\Repository\UserRepository;
use App\Service\PasswordLinkService;
use App\Service\SecurityLogService;
use App\Storage\CloudflareImageStorage;
use App\Storage\LocalImageStorage;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Pictures go to Cloudflare as soon as its settings are filled in.
        $this->app->bind(ImageStorage::class, fn () => config('filesystems.disks.r2.bucket') ? new CloudflareImageStorage : new LocalImageStorage);
    }

    public function boot(): void
    {
        $isLive = (bool) $this->app->environment('production');

        // Slow queries in loops and misspelled fields fail loudly while developing.
        Model::shouldBeStrict(! $isLive);

        if ($isLive) {
            // Error pages with code and settings must never show on the live website.
            config(['app.debug' => false]);
            URL::forceScheme('https');
            // Blocks migrate:fresh, db:wipe and similar commands.
            DB::prohibitDestructiveCommands();
        }

        // On the live website, passwords from known data leaks are refused too.
        Password::defaults(fn () => $isLive
            ? Password::min(12)->letters()->numbers()->uncompromised()
            : Password::min(12)->letters()->numbers());

        ResetPassword::createUrlUsing(PasswordLinkService::url(...));

        $this->logSecurityEvents();
        $this->limitRequests();
    }

    private function logSecurityEvents(): void
    {
        Event::listen(function (Login $event) {
            if ($event->user instanceof User) {
                app(UserRepository::class)->recordLogin($event->user);
                app(SecurityLogService::class)->record('Logged in', $event->user);
            }
        });
        Event::listen(fn (Failed $event) => app(SecurityLogService::class)
            ->record('Log in failed', $event->user instanceof User ? $event->user : null));
    }

    private function limitRequests(): void
    {
        $tooMany = function (Request $request): JsonResponse {
            app(SecurityLogService::class)->record('Too many tries', details: ['path' => $request->path()]);

            return response()->json(['message' => 'Too many tries. Please wait a while and try again.'], 429);
        };

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(180)->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('login', function (Request $request) use ($tooMany) {
            $account = mb_strtolower(trim((string) $request->string('user_id')));

            return [
                Limit::perMinute(5)->by("login:{$account}|{$request->ip()}")->response($tooMany),
                Limit::perMinute(30)->by("login:{$request->ip()}")->response($tooMany),
                // Also when the guesses come from many computers at once.
                Limit::perMinutes(15, 20)->by("login-account:{$account}")->response($tooMany),
            ];
        });

        RateLimiter::for('password', fn (Request $request) => Limit::perMinute(5)->by("password:{$request->path()}|{$request->ip()}")->response($tooMany));
        RateLimiter::for('messages', fn (Request $request) => Limit::perMinute(20)->by('messages:'.$request->user()->id)->response($tooMany));
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(30)->by('uploads:'.$request->user()->id)->response($tooMany));
    }
}

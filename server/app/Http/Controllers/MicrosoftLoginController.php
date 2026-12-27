<?php

namespace App\Http\Controllers;

use App\Enums\Website;
use App\Guard\LoginGuard;
use App\Service\MicrosoftLoginService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Throwable;

class MicrosoftLoginController extends Controller
{
    public function __construct(private MicrosoftLoginService $microsoftLoginService) {}

    public function url(Request $request): JsonResponse
    {
        abort_unless($this->microsoftLoginService->isSetUp(), 503, "Microsoft log in isn't set up yet. Please contact the school.");

        return response()->json(['url' => $this->microsoftLoginService->url($request)]);
    }

    /** Microsoft sends the browser back here. */
    public function callback(Request $request): RedirectResponse
    {
        $website = $this->microsoftLoginService->startedOn($request);

        if ($request->query('error') === 'access_denied') {
            return $this->backToLogin($website, 'cancelled');
        }

        try {
            $user = $this->microsoftLoginService->userFrom($request);
        } catch (Throwable $e) {
            report($e);

            return $this->backToLogin($website, 'failed');
        }

        if (! $user) {
            return $this->backToLogin($website, 'not_registered');
        }

        if (! LoginGuard::canUseWebsite($user, $website)) {
            return $this->backToLogin($website, 'not_student');
        }

        // Start clean, in case someone else was still logged in here.
        $request->session()->invalidate();
        Auth::guard('web')->login($user);

        // The website knows where each kind of user starts.
        return redirect()->away($website->url().'/');
    }

    private function backToLogin(Website $website, string $reason): RedirectResponse
    {
        return redirect()->away($website->url().'/?login_error='.$reason);
    }
}

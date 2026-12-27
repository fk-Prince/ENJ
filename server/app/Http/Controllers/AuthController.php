<?php

namespace App\Http\Controllers;

use App\Enums\Website;
use App\Http\Resources\UserResource;
use App\Service\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function __construct(private AuthService $authService) {}

    public function login(Request $request): UserResource
    {
        $input = $request->validate([
            'user_id' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['boolean'],
        ]);

        $this->authService->login($input['user_id'], $input['password'], $request->boolean('remember'), Website::ofPage($request));
        $request->session()->regenerate();

        return new UserResource($request->user());
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    /** At the first log in, see EnsureOwnPassword. */
    public function chooseOwnPassword(Request $request): UserResource
    {
        // Later it would have to ask for the old password too.
        abort_unless($request->user()->must_change_password, 403);
        $input = $request->validate(['password' => ['required', 'string', 'max:255', 'confirmed', Password::defaults()]]);

        $this->authService->chooseOwnPassword($request->user(), $input['password']);
        $request->session()->regenerate();

        return new UserResource($request->user());
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $this->authService->sendResetLink($request->validate(['email' => ['required', 'email', 'max:255']])['email']);

        return response()->json(['message' => 'If that email belongs to an admin account, a reset link is on its way.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $this->authService->resetPassword($request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]));

        return response()->json(['message' => 'Your password is changed. You can log in now.']);
    }
}

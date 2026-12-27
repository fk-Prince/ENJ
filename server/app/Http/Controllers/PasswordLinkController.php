<?php

namespace App\Http\Controllers;

use App\Guard\UserGuard;
use App\Models\User;
use App\Service\PasswordLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PasswordLinkController extends Controller
{
    public function __construct(private PasswordLinkService $passwordLinkService) {}

    public function store(Request $request, User $user): JsonResponse
    {
        UserGuard::requireManage($request->user(), $user);
        UserGuard::requireChangeLogin($request->user(), $user);

        return response()->json(['password_link' => $this->passwordLinkService->renew($user, $request->user())]);
    }
}

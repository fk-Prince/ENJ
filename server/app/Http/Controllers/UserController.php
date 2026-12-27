<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Guard\UserGuard;
use App\Http\Requests\CheckUserRequest;
use App\Http\Requests\SaveUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Service\DocumentService;
use App\Service\PasswordLinkService;
use App\Service\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function __construct(private UserService $userService) {}

    public function index(Request $request)
    {
        $input = $request->validate([
            'role' => ['nullable', Rule::enum(UserRole::class)],
            'search' => ['nullable', 'string', 'max:100'],
            'school' => ['nullable', 'uuid'],
            'staff' => ['nullable', 'boolean'],
        ]);

        return UserResource::collection($this->userService->listUser($request->user(), $input['role'] ?? null, $input['search'] ?? null, $input['school'] ?? null, $request->boolean('staff')));
    }

    public function show(Request $request, User $user): UserResource
    {
        UserGuard::requireManage($request->user(), $user);

        return new UserResource($user);
    }

    /** One step of the form for staff. The rules do all the work. Naming the person here is what loads them for the rules. */
    public function check(CheckUserRequest $request, ?User $user = null): Response
    {
        return response()->noContent();
    }

    /** Staff who log in with a password get a link to choose it. It is only in this answer. */
    public function store(SaveUserRequest $request, PasswordLinkService $passwordLinkService): JsonResponse
    {
        $user = $this->userService->createUser($request->account());
        $link = $user->personel ? $passwordLinkService->create($user) : null;

        return (new UserResource($user))->additional($link ? ['password_link' => $link] : [])->response()->setStatusCode(201);
    }

    public function update(SaveUserRequest $request, User $user): UserResource
    {
        // Changing your own password would log you out if the logged-in user didn't know about it.
        $user = $user->is($request->user()) ? $request->user() : $user;

        return new UserResource($this->userService->updateUser($user, $request->account(), $request->user()));
    }

    /** Of someone who works at the school. */
    public function document(Request $request, User $user, string $document, DocumentService $documentService)
    {
        UserGuard::requireManage($request->user(), $user);

        return $documentService->download($user->personel?->documents, $document);
    }

    public function addGuardian(Request $request, User $user): Response
    {
        UserGuard::requireManage($request->user(), $user);
        $input = $request->validate([
            'guardian_uuid' => ['required', 'uuid'],
            'relationship' => ['required', Rule::in(['mother', 'father', 'guardian'])],
        ]);
        $this->userService->addGuardian($user, $input['guardian_uuid'], $input['relationship'], $request->user());

        return response()->noContent();
    }

    public function removeGuardian(Request $request, User $user, User $guardian): Response
    {
        UserGuard::requireManage($request->user(), $user);
        $this->userService->removeGuardian($user, $guardian);

        return response()->noContent();
    }
}

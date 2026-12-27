<?php

namespace App\Http\Controllers;

use App\Guard\ProfileGuard;
use App\Guard\UserGuard;
use App\Http\Resources\PersonResource;
use App\Http\Resources\ProfileResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Service\PeopleService;
use App\Service\ProfileService;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ProfileController extends Controller
{
    public function __construct(private ProfileService $profileService, private PeopleService $peopleService) {}

    public function show(Request $request, User $user): ProfileResource
    {
        ProfileGuard::requireView($request->user(), $user);

        return new ProfileResource($this->profileService->details($user, $request->user()));
    }

    /** What people may change about themselves. Names, numbers and log in details are for admins. */
    public function updateOwn(Request $request): UserResource
    {
        $request->validate([
            'about' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,png,webp', 'max:2048'],
        ]);

        return new UserResource($this->profileService->updateOwn($request->user(), [...$request->only('about'), 'photo' => $request->file('photo')]));
    }

    public function updateSettings(Request $request): UserResource
    {
        return new UserResource($this->profileService->updateSettings($request->user(), $request->validate(Settings::rules())));
    }

    public function friends(Request $request, User $user)
    {
        ProfileGuard::requireFriends($request->user(), $user);

        return PersonResource::collection($this->peopleService->friends($user)->map(fn ($friendship) => $friendship->requester->is($user) ? $friendship->addressee : $friendship->requester));
    }

    public function logOut(Request $request, User $user): Response
    {
        UserGuard::requireManage($request->user(), $user);
        $this->profileService->logOutEverywhere($user, $request->user());

        return response()->noContent();
    }
}

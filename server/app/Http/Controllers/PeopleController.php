<?php

namespace App\Http\Controllers;

use App\Guard\FriendshipGuard;
use App\Http\Resources\FriendshipResource;
use App\Http\Resources\PersonResource;
use App\Models\Friendship;
use App\Service\PeopleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The Users page of a student. */
class PeopleController extends Controller
{
    public function __construct(private PeopleService $peopleService) {}

    public function friends(Request $request)
    {
        return FriendshipResource::collection($this->peopleService->friends($request->user()));
    }

    public function requests(Request $request)
    {
        return FriendshipResource::collection($this->peopleService->requests($request->user()));
    }

    public function classmates(Request $request)
    {
        $input = $request->validate(['search' => ['nullable', 'string', 'max:100']]);

        return PersonResource::collection($this->peopleService->classmates($request->user(), $input['search'] ?? null));
    }

    public function teachers(Request $request)
    {
        return PersonResource::collection($this->peopleService->teachers($request->user()));
    }

    public function parents(Request $request)
    {
        return PersonResource::collection($this->peopleService->parents($request->user()));
    }

    public function sendRequest(Request $request): JsonResponse
    {
        $input = $request->validate(['user_uuid' => ['required', 'uuid']]);
        $friendship = $this->peopleService->sendRequest($request->user(), $input['user_uuid']);

        return response()->json(['data' => ['uuid' => $friendship->uuid]], 201);
    }

    public function accept(Request $request, Friendship $friendship): Response
    {
        FriendshipGuard::requireReceiver($request->user(), $friendship);
        $this->peopleService->accept($friendship, $request->user());

        return response()->noContent();
    }

    public function remove(Request $request, Friendship $friendship): Response
    {
        FriendshipGuard::requireMember($request->user(), $friendship);
        $this->peopleService->remove($friendship);

        return response()->noContent();
    }
}

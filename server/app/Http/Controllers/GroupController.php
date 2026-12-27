<?php

namespace App\Http\Controllers;

use App\Guard\GroupGuard;
use App\Guard\SchoolGuard;
use App\Http\Resources\GroupResource;
use App\Models\Group;
use App\Service\GroupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Groups are turned off with is_active, never deleted. */
class GroupController extends Controller
{
    public function __construct(private GroupService $groupService) {}

    public function index(Request $request)
    {
        return GroupResource::collection($this->groupService->listGroup($request->user()));
    }

    public function show(Request $request, Group $group): GroupResource
    {
        GroupGuard::requireView($request->user(), $group);

        return new GroupResource($this->groupService->withMembers($group));
    }

    public function store(Request $request): JsonResponse
    {
        $group = $this->groupService->createGroup($request->validate($this->rules('required')), $request->user());

        return (new GroupResource($group))->response()->setStatusCode(201);
    }

    public function update(Request $request, Group $group): GroupResource
    {
        SchoolGuard::requireCovers($request->user(), $group->school_id);

        return new GroupResource($this->groupService->updateGroup($group, $request->validate($this->rules('sometimes')), $request->user()));
    }

    private function rules(string $required): array
    {
        return [
            'name' => [$required, 'string', 'max:100'],
            'school_uuid' => ['nullable', 'uuid'],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'member_uuids' => ['sometimes', 'array', 'max:1000'],
            'member_uuids.*' => ['uuid', 'distinct'],
        ];
    }
}

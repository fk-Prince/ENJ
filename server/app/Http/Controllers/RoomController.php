<?php

namespace App\Http\Controllers;

use App\Guard\RoomGuard;
use App\Http\Resources\RoomResource;
use App\Models\Room;
use App\Service\RoomService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The rooms of a school with their chairs, and which classes use them. See routes/api.php and RoomGuard. */
class RoomController extends Controller
{
    public function __construct(private RoomService $roomService) {}

    public function index(Request $request)
    {
        $input = $request->validate(['school' => ['nullable', 'uuid'], 'term' => ['nullable', 'uuid']]);

        return RoomResource::collection($this->roomService->listRoom($request->user(), $input));
    }

    public function show(Request $request, Room $room): RoomResource
    {
        RoomGuard::requireView($request->user(), $room);

        return new RoomResource($this->roomService->details($room, $request->validate(['term' => ['nullable', 'uuid']])['term'] ?? null));
    }

    public function store(Request $request): JsonResponse
    {
        $room = $this->roomService->createRoom($this->input($request), $request->user());

        return (new RoomResource($room))->response()->setStatusCode(201);
    }

    public function update(Request $request, Room $room): RoomResource
    {
        RoomGuard::requireManage($request->user(), $room);

        return new RoomResource($this->roomService->updateRoom($room, $this->input($request, $room)));
    }

    private function input(Request $request, ?Room $room = null): array
    {
        $required = $room ? 'sometimes' : 'required';

        return $request->validate([
            // Only for a new room: it stays in its school. And instead of deleting it, it is turned off.
            ...($room ? ['is_active' => ['sometimes', 'required', 'boolean']] : ['school_uuid' => ['nullable', 'uuid']]),
            'name' => [$required, 'required', 'string', 'max:50'],
            'floor' => ['sometimes', 'nullable', 'numeric', 'integer', 'between:0,200'],
            'rows_count' => [$required, 'required', 'numeric', 'integer', 'between:1,20'],
            'columns_count' => [$required, 'required', 'numeric', 'integer', 'between:1,20'],
            // The place of each, like "2-5". Whether they fit in the room is checked in RoomService.
            'chairs' => [$required, 'bail', 'required', 'array', 'list', 'max:400'],
            'chairs.*' => ['bail', 'required', 'string', 'regex:/\A[1-9]\d?-[1-9]\d?\z/', 'distinct:strict'],
        ], [
            'chairs.required' => 'Keep at least one chair.',
            'chairs.max' => 'A room has up to :max chairs.',
            'chairs.*.regex' => 'Choose a chair of this room.',
            'chairs.*.distinct' => 'This chair is in the list twice.',
        ], ['rows_count' => 'number of rows', 'columns_count' => 'number of columns']);
    }
}

<?php

namespace App\Http\Controllers;

use App\Guard\ClassGuard;
use App\Models\CourseClass;
use App\Models\Room;
use App\Service\SeatService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The seat plan of a class. The teacher and the admins change it, the registrar only sees it. */
class SeatController extends Controller
{
    public function __construct(private SeatService $seatService) {}

    public function show(Request $request, CourseClass $class): JsonResponse
    {
        ClassGuard::requireViewStudents($request->user(), $class);

        return response()->json(['data' => $this->seatService->seats($class, $request->user())]);
    }

    public function update(Request $request, CourseClass $class, Room $room): JsonResponse
    {
        ClassGuard::requireManage($request->user(), $class);
        $input = $request->validate([
            // All of them. Who isn't in it has no chair in this room.
            'seats' => ['present', 'array', 'list', 'max:400'],
            'seats.*.chair' => ['bail', 'required', 'string', 'distinct'],
            'seats.*.student_uuid' => ['bail', 'required', 'uuid', 'distinct:ignore_case'],
        ], [
            'seats.*.chair.distinct' => 'Give this chair to only one student.',
            'seats.*.student_uuid.distinct' => 'Give this student only one chair.',
        ]);
        $this->seatService->assign($class, $room, $input['seats']);

        return response()->json(['data' => $this->seatService->seats($class, $request->user())]);
    }
}

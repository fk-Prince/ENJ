<?php

namespace App\Http\Controllers;

use App\Enums\StudentLevel;
use App\Http\Resources\EnrollStudentResource;
use App\Service\EnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The Enrollment page of the office. For one class, see ClassController. */
class EnrollmentController extends Controller
{
    public function __construct(private EnrollmentService $enrollmentService) {}

    public function students(Request $request)
    {
        $input = $request->validate([
            'term' => ['nullable', 'uuid'],
            'school' => ['nullable', 'uuid'],
            'search' => ['nullable', 'string', 'max:100'],
            'level' => ['nullable', Rule::enum(StudentLevel::class)],
            'year_level' => ['nullable', 'integer', 'between:1,12'],
            'group' => ['nullable', 'uuid'],
            'without' => ['nullable', 'boolean'],
        ]);

        return EnrollStudentResource::collection($this->enrollmentService->listStudent($request->user(), $input));
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'student_uuids' => ['required', 'array', 'max:500'],
            'student_uuids.*' => ['uuid', 'distinct'],
            'class_uuids' => ['required', 'array', 'max:30'],
            'class_uuids.*' => ['uuid', 'distinct'],
        ]);

        return response()->json($this->enrollmentService->enroll($request->user(), $input['student_uuids'], $input['class_uuids']));
    }
}

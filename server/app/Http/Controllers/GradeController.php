<?php

namespace App\Http\Controllers;

use App\Enums\GradePeriod;
use App\Guard\ClassGuard;
use App\Models\CourseClass;
use App\Service\GradeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The grades of a class for each period. Only for its teacher and the admins, not for registrars. */
class GradeController extends Controller
{
    public function __construct(private GradeService $gradeService) {}

    public function show(Request $request, CourseClass $class): JsonResponse
    {
        ClassGuard::requireManage($request->user(), $class);

        return response()->json(['data' => $this->gradeService->ofClass($class)]);
    }

    public function update(Request $request, CourseClass $class): JsonResponse
    {
        ClassGuard::requireManage($request->user(), $class);
        $input = $request->validate([
            'grades' => ['required', 'array', 'list', 'max:2000'],
            'grades.*.student_uuid' => ['bail', 'required', 'uuid'],
            'grades.*.period' => ['bail', 'required', Rule::enum(GradePeriod::class)],
            'grades.*.grade' => ['bail', 'present', 'nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
        ], ['grades.*.grade' => 'Enter a grade from 0 to 100, with up to 2 decimals.']);
        $this->gradeService->record($class, $input['grades'], $request->user());

        return response()->json(['data' => $this->gradeService->ofClass($class)]);
    }
}

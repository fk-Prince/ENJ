<?php

namespace App\Http\Controllers;

use App\Enums\AcademicStatus;
use App\Guard\TermEnrollmentGuard;
use App\Http\Resources\TermEnrollmentResource;
use App\Models\CourseClass;
use App\Models\TermEnrollment;
use App\Service\EnrollmentSubjectService;
use App\Service\TermEnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Step 4 of an enrollment, and changing a class once the student is enrolled. The other steps are in TermEnrollmentController. */
class EnrollmentSubjectController extends Controller
{
    public function __construct(private EnrollmentSubjectService $enrollmentSubjectService, private TermEnrollmentService $termEnrollmentService) {}

    /** For the student in the portal: every course of their program and which are done. */
    public function curriculum(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->enrollmentSubjectService->curriculum($request->user())]);
    }

    public function show(Request $request, TermEnrollment $enrollment): JsonResponse
    {
        TermEnrollmentGuard::requireManage($request->user(), $enrollment);

        return response()->json(['data' => $this->enrollmentSubjectService->options($enrollment)]);
    }

    public function check(Request $request, TermEnrollment $enrollment): JsonResponse
    {
        TermEnrollmentGuard::requireManage($request->user(), $enrollment);
        $input = $request->validate(['class_uuids' => ['present', 'array', 'max:30'], 'class_uuids.*' => ['bail', 'required', 'uuid', 'distinct']]);

        return response()->json(['data' => $this->enrollmentSubjectService->check($enrollment, $input['class_uuids'])]);
    }

    public function update(Request $request, TermEnrollment $enrollment): TermEnrollmentResource
    {
        TermEnrollmentGuard::requireChange($request->user(), $enrollment);
        $input = $request->validate([
            'academic_status' => ['required', Rule::enum(AcademicStatus::class)],
            'section' => ['exclude_unless:academic_status,regular', 'required', 'string', 'max:30'],
            'class_uuids' => ['exclude_unless:academic_status,irregular', 'required', 'array', 'max:30'],
            'class_uuids.*' => ['exclude_unless:academic_status,irregular', 'bail', 'required', 'uuid', 'distinct'],
            'override_reason' => ['nullable', 'string', 'max:500'],
        ], ['academic_status.required' => 'Choose regular or irregular.', 'section.required' => 'Choose a section.']);

        return new TermEnrollmentResource($this->termEnrollmentService->withDetails($this->enrollmentSubjectService->choose($enrollment, $input, $request->user())));
    }

    /** The other classes of its course, for someone who is enrolled. */
    public function others(Request $request, TermEnrollment $enrollment, CourseClass $class): JsonResponse
    {
        TermEnrollmentGuard::requireManage($request->user(), $enrollment);

        return response()->json(['data' => $this->enrollmentSubjectService->others($enrollment, $class)]);
    }

    /** From this class to another one of the same course. */
    public function changeClass(Request $request, TermEnrollment $enrollment, CourseClass $class): TermEnrollmentResource
    {
        TermEnrollmentGuard::requireManage($request->user(), $enrollment);
        $input = $request->validate(['class_uuid' => ['bail', 'required', 'uuid']], ['class_uuid.required' => 'Choose a class.']);

        return new TermEnrollmentResource($this->termEnrollmentService->withDetails($this->enrollmentSubjectService->changeClass($enrollment, $class, $input['class_uuid'], $request->user())));
    }

    public function updateResult(Request $request, TermEnrollment $enrollment): Response
    {
        TermEnrollmentGuard::requireChange($request->user(), $enrollment);
        $input = $request->validate([
            'course_uuid' => ['required', 'uuid'],
            'term_uuid' => ['required', 'uuid'],
            'result' => ['present', 'nullable', Rule::in(['passed', 'failed'])],
        ]);
        $this->enrollmentSubjectService->recordResult($enrollment, $input['course_uuid'], $input['term_uuid'], $input['result'], $request->user());

        return response()->noContent();
    }
}

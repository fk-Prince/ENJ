<?php

namespace App\Http\Controllers;

use App\Enums\EnrollmentStatus;
use App\Guard\TermEnrollmentGuard;
use App\Http\Requests\SaveEnrollmentDocumentsRequest;
use App\Http\Requests\SaveEnrollmentPreviousSchoolRequest;
use App\Http\Requests\SaveEnrollmentStartRequest;
use App\Http\Requests\SaveEnrollmentStudentRequest;
use App\Http\Resources\OwnEnrollmentResource;
use App\Http\Resources\StudentRecordResource;
use App\Http\Resources\TermEnrollmentResource;
use App\Models\TermEnrollment;
use App\Service\DocumentService;
use App\Service\MicrosoftAccountService;
use App\Service\TermEnrollmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** The Enrollment page: one student in one term. For the subjects, see EnrollmentSubjectController. */
class TermEnrollmentController extends Controller
{
    public function __construct(private TermEnrollmentService $termEnrollmentService) {}

    public function records(Request $request)
    {
        $input = $request->validate(['search' => ['nullable', 'string', 'max:100']]);

        return StudentRecordResource::collection($this->termEnrollmentService->listRecord($request->user(), $input['search'] ?? null));
    }

    public function index(Request $request)
    {
        $input = $request->validate([
            'status' => ['nullable', Rule::enum(EnrollmentStatus::class)],
            'term' => ['nullable', 'uuid'],
            'school' => ['nullable', 'uuid'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        return TermEnrollmentResource::collection($this->termEnrollmentService->listEnrollment($request->user(), $input))
            ->additional(['meta' => ['counts' => $this->termEnrollmentService->countByStatus($request->user(), $input)]]);
    }

    /** For a student. */
    public function own(Request $request)
    {
        return OwnEnrollmentResource::collection($this->termEnrollmentService->listOwn($request->user()));
    }

    public function store(SaveEnrollmentStartRequest $request): JsonResponse
    {
        return (new TermEnrollmentResource($this->termEnrollmentService->saveStart($request->user(), null, $request->validated())))->response()->setStatusCode(201);
    }

    public function show(Request $request, TermEnrollment $enrollment): TermEnrollmentResource
    {
        TermEnrollmentGuard::requireManage($request->user(), $enrollment);

        return new TermEnrollmentResource($this->termEnrollmentService->withDetails($enrollment));
    }

    public function updateStart(SaveEnrollmentStartRequest $request, TermEnrollment $enrollment): TermEnrollmentResource
    {
        return new TermEnrollmentResource($this->termEnrollmentService->saveStart($request->user(), $enrollment, $request->validated()));
    }

    public function updateStudent(SaveEnrollmentStudentRequest $request, TermEnrollment $enrollment): TermEnrollmentResource
    {
        return new TermEnrollmentResource($this->termEnrollmentService->saveStudent($request->user(), $enrollment, $request->info()));
    }

    public function updatePreviousSchool(SaveEnrollmentPreviousSchoolRequest $request, TermEnrollment $enrollment): TermEnrollmentResource
    {
        return new TermEnrollmentResource($this->termEnrollmentService->savePreviousSchool($request->user(), $enrollment, $request->previousSchool(), $request->credits()));
    }

    public function updateDocuments(SaveEnrollmentDocumentsRequest $request, TermEnrollment $enrollment): TermEnrollmentResource
    {
        return new TermEnrollmentResource($this->termEnrollmentService->saveDocuments($request->user(), $enrollment, $request->validated()));
    }

    public function document(Request $request, TermEnrollment $enrollment, string $document, DocumentService $documentService)
    {
        TermEnrollmentGuard::requireManage($request->user(), $enrollment);

        return $documentService->download($enrollment->documents, $document);
    }

    public function submit(Request $request, TermEnrollment $enrollment): TermEnrollmentResource
    {
        return new TermEnrollmentResource($this->termEnrollmentService->submit($request->user(), $enrollment));
    }

    public function approve(Request $request, TermEnrollment $enrollment): TermEnrollmentResource
    {
        return new TermEnrollmentResource($this->termEnrollmentService->approve($request->user(), $enrollment));
    }

    /** For correction. "return" is a word of PHP itself. */
    public function giveBack(Request $request, TermEnrollment $enrollment): TermEnrollmentResource
    {
        TermEnrollmentGuard::requireManage($request->user(), $enrollment);
        $input = $request->validate(['note' => ['required', 'string', 'max:1000']], ['note.required' => 'Enter what has to be corrected.']);

        return new TermEnrollmentResource($this->termEnrollmentService->giveBack($request->user(), $enrollment, $input['note']));
    }

    /** Someone new gets their account now. The school email is only needed when the eLMS doesn't make the Microsoft account. */
    public function enroll(Request $request, TermEnrollment $enrollment, MicrosoftAccountService $microsoftAccountService): TermEnrollmentResource
    {
        TermEnrollmentGuard::requireStatus($request->user(), $enrollment, EnrollmentStatus::Paid);
        $input = $request->validate([
            'email' => $enrollment->student_type->hasRecord() || $microsoftAccountService->isOn() ? ['exclude'] : ['required', 'email', 'max:255'],
        ], ['email.required' => 'Enter the school email address.']);

        return $this->withAccount(...$this->termEnrollmentService->enroll($request->user(), $enrollment, $input['email'] ?? null));
    }

    public function makeMicrosoftAccount(Request $request, TermEnrollment $enrollment): TermEnrollmentResource
    {
        return $this->withAccount(...$this->termEnrollmentService->makeMicrosoftAccount($request->user(), $enrollment));
    }

    /**
     * The first password is only sent this once.
     *
     * @param  array{email: string, password: string}|null  $account
     */
    private function withAccount(TermEnrollment $enrollment, ?array $account): TermEnrollmentResource
    {
        return (new TermEnrollmentResource($enrollment))->additional(['microsoft_account' => $account]);
    }

    public function destroy(Request $request, TermEnrollment $enrollment): Response
    {
        $this->termEnrollmentService->deleteEnrollment($request->user(), $enrollment);

        return response()->noContent();
    }
}

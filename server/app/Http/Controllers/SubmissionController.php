<?php

namespace App\Http\Controllers;

use App\Guard\ActivityGuard;
use App\Guard\CourseGuard;
use App\Guard\SubmissionGuard;
use App\Http\Resources\SubmissionResource;
use App\Models\Activity;
use App\Models\Submission;
use App\Service\FileService;
use App\Service\QuizService;
use App\Service\SubmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SubmissionController extends Controller
{
    private const STUDENTS_ONLY = 'Only students can submit files.';

    public function __construct(private SubmissionService $submissionService) {}

    public function index(Request $request, Activity $activity, QuizService $quizService)
    {
        CourseGuard::requireManage($request->user(), $activity->course);
        $input = $request->validate(['class' => ['nullable', 'uuid']]);
        $quizService->submitExpired($activity);

        return SubmissionResource::collection($this->submissionService->list($activity, $request->user(), $input['class'] ?? null));
    }

    public function store(Request $request, Activity $activity): JsonResponse
    {
        $class = ActivityGuard::requireStudent($request->user(), $activity, self::STUDENTS_ONLY);
        $request->validate(['file' => FileService::rules(), 'later' => ['sometimes', 'boolean']]);

        if ($request->boolean('later')) {
            $draft = $this->submissionService->saveDraft($activity, $class, $request->user(), $request->file('file'));

            return response()->json(['data' => ['file' => $draft->file->only(['uuid', 'name', 'size_bytes']), 'saved_at' => $draft->saved_at]], 201);
        }
        $submission = $this->submissionService->submit($activity, $class, $request->user(), $request->file('file'));

        return (new SubmissionResource($submission))->response()->setStatusCode(201);
    }

    public function submitDraft(Request $request, Activity $activity): JsonResponse
    {
        $class = ActivityGuard::requireStudent($request->user(), $activity, self::STUDENTS_ONLY);

        return (new SubmissionResource($this->submissionService->submitDraft($activity, $class, $request->user())))->response()->setStatusCode(201);
    }

    public function destroyDraft(Request $request, Activity $activity): Response
    {
        $class = ActivityGuard::requireStudent($request->user(), $activity, self::STUDENTS_ONLY);
        $this->submissionService->removeDraft($activity, $class, $request->user());

        return response()->noContent();
    }

    public function grade(Request $request, Submission $submission): SubmissionResource
    {
        SubmissionGuard::requireGrade($request->user(), $submission);
        $input = $request->validate([
            'score' => ['required', 'numeric', 'min:0', "max:{$submission->activity->max_score}"],
            'feedback' => ['nullable', 'string', 'max:5000'],
            'number' => ['nullable', 'integer'],
        ]);
        $number = isset($input['number']) ? (int) $input['number'] : null;

        return new SubmissionResource($this->submissionService->grade($submission, $request->user(), (float) $input['score'], $input['feedback'] ?? null, $number));
    }
}

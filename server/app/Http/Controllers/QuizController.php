<?php

namespace App\Http\Controllers;

use App\Enums\ActivityType;
use App\Guard\ActivityGuard;
use App\Http\Resources\QuizAttemptResource;
use App\Http\Resources\QuizResource;
use App\Http\Resources\SubmissionResource;
use App\Models\Activity;
use App\Service\QuizService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class QuizController extends Controller
{
    public function __construct(private QuizService $quizService) {}

    /** Starts the time, or goes on when the student comes back. Only now they get the questions. */
    public function start(Request $request, Activity $activity): JsonResponse
    {
        $class = ActivityGuard::requireStudent($request->user(), $activity, 'Only students can answer a quiz.');
        $quiz = $this->quizService->start($activity, $class, $request->user());

        return response()->json(['data' => [
            ...(new QuizAttemptResource($quiz->quizAttempts->first()))->resolve($request),
            'quiz' => (new QuizResource($quiz))->resolve($request),
        ]]);
    }

    /** While the student works, so nothing is lost when the browser closes. */
    public function saveAnswers(Request $request, Activity $activity): JsonResponse
    {
        $class = ActivityGuard::requireStudent($request->user(), $activity, 'Only students can answer a quiz.');
        $attempt = $this->quizService->saveAnswers($activity, $class, $request->user(), $this->answers($request, $activity));

        return response()->json(['data' => Arr::except((new QuizAttemptResource($attempt))->resolve($request), 'answers')]);
    }

    public function store(Request $request, Activity $activity): JsonResponse
    {
        $class = ActivityGuard::requireStudent($request->user(), $activity, 'Only students can answer a quiz.');
        $submission = $this->quizService->submit($activity, $class, $request->user(), $this->answers($request, $activity));

        return (new SubmissionResource($submission))->response()->setStatusCode(201);
    }

    private function answers(Request $request, Activity $activity): array
    {
        return $request->validate([
            'answers' => ['present', 'array'],
            'answers.*' => ['nullable', $activity->type === ActivityType::MultipleChoice ? 'integer' : 'string'],
        ])['answers'];
    }
}

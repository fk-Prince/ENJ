<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Guard\ActivityGuard;
use App\Guard\CourseGuard;
use App\Http\Requests\SaveActivityRequest;
use App\Http\Requests\ScheduleActivityRequest;
use App\Http\Resources\ActivityResource;
use App\Models\Activity;
use App\Models\Course;
use App\Models\CourseClass;
use App\Service\ActivityService;
use App\Service\QuizService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ActivityController extends Controller
{
    public function __construct(private ActivityService $activityService, private QuizService $quizService) {}

    /** The calendar page asks for about one month at a time. */
    public function calendar(Request $request)
    {
        $input = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);

        return ActivityResource::collection($this->activityService->dueBetween($request->user(), $input['from'], $input['to']));
    }

    /** For the small calendar on Home and "Due soon". */
    public function index(Request $request)
    {
        return ActivityResource::collection($this->activityService->upcoming($request->user()));
    }

    /** For students, on Home and Assignments. */
    public function overdue(Request $request)
    {
        return ActivityResource::collection($this->activityService->overdue($request->user()));
    }

    /** For teachers, on Home and Assignments. */
    public function toGrade(Request $request)
    {
        return ActivityResource::collection($this->activityService->toGrade($request->user()));
    }

    public function show(Request $request, Activity $activity): ActivityResource
    {
        ActivityGuard::requireView($request->user(), $activity);
        $this->quizService->submitExpired($activity, $request->user()->hasRole(UserRole::Student) ? $request->user() : null);

        return new ActivityResource($this->activityService->withSubmissionOf($activity, $request->user()));
    }

    public function store(SaveActivityRequest $request, Course $course): JsonResponse
    {
        $activity = $this->activityService->createActivity($course, $request->details(), $request->file('file'), $request->user(), $request->courseClass(), $request->plan());

        return (new ActivityResource($activity))->response()->setStatusCode(201);
    }

    public function update(SaveActivityRequest $request, Activity $activity): ActivityResource
    {
        return new ActivityResource($this->activityService->updateActivity($activity, $request->details(), $request->file('file'), $request->user(), $request->courseClass(), $request->plan()));
    }

    /** Gives a section to a class, or changes the due date there. */
    public function schedule(ScheduleActivityRequest $request, CourseClass $class, Activity $activity): ActivityResource
    {
        return new ActivityResource($this->activityService->schedule($class, $activity, $request->plan()));
    }

    public function destroy(Request $request, Activity $activity): Response
    {
        ActivityGuard::requireEdit($request->user(), $activity);
        CourseGuard::requireUnused($request->user(), CourseClass::whereHas('activities', fn ($activities) => $activities->whereKey($activity->id)));
        $this->activityService->deleteActivity($activity);

        return response()->noContent();
    }

    public function finish(Request $request, Activity $activity): Response
    {
        $class = ActivityGuard::requireStudent($request->user(), $activity, 'Only students can finish this.');
        $this->activityService->finish($activity, $class, $request->user());

        return response()->noContent();
    }

    public function unfinish(Request $request, Activity $activity): Response
    {
        $class = ActivityGuard::requireStudent($request->user(), $activity, 'Only students can finish this.');
        $this->activityService->unfinish($activity, $class, $request->user());

        return response()->noContent();
    }
}

<?php

namespace App\Http\Controllers;

use App\Guard\UserGuard;
use App\Http\Resources\AwardResource;
use App\Http\Resources\CourseResource;
use App\Models\Award;
use App\Service\AwardService;
use App\Service\MasteryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AwardController extends Controller
{
    public function __construct(private AwardService $awardService) {}

    public function index(Request $request)
    {
        return AwardResource::collection($this->awardService->listAward($request->user()));
    }

    /** Average score of the student in each course. */
    public function mastery(Request $request, MasteryService $masteryService): JsonResponse
    {
        return response()->json(['data' => $masteryService->perCourse($request->user())
            ->map(fn (array $row) => [...$row, 'course' => CourseResource::brief($row['course'])])]);
    }

    public function store(Request $request): JsonResponse
    {
        $award = $this->awardService->createAward($request->validate(['student_uuid' => ['required', 'uuid'], ...$this->rules('required')]), $request->user());

        return (new AwardResource($award))->response()->setStatusCode(201);
    }

    public function update(Request $request, Award $award): AwardResource
    {
        UserGuard::requireManage($request->user(), $award->student);

        return new AwardResource($this->awardService->updateAward($award, $request->validate($this->rules('sometimes'))));
    }

    public function destroy(Request $request, Award $award): Response
    {
        UserGuard::requireManage($request->user(), $award->student);
        $this->awardService->deleteAward($award);

        return response()->noContent();
    }

    private function rules(string $required): array
    {
        return [
            'title' => [$required, 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:200'],
            'course_uuid' => ['bail', 'nullable', 'uuid', 'exists:courses,uuid'],
        ];
    }
}

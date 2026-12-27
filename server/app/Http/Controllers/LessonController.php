<?php

namespace App\Http\Controllers;

use App\Guard\CourseGuard;
use App\Http\Resources\LessonResource;
use App\Models\Course;
use App\Models\CourseClass;
use App\Models\Lesson;
use App\Service\LessonService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Lessons are shown to people as modules. Only admins may change them, see routes/api.php. */
class LessonController extends Controller
{
    public function __construct(private LessonService $lessonService) {}

    public function store(Request $request, Course $course): JsonResponse
    {
        $lesson = $this->lessonService->createLesson($course, $request->validate($this->rules('required')), $request->file('cover'));

        return (new LessonResource($lesson))->response()->setStatusCode(201);
    }

    public function update(Request $request, Lesson $lesson): LessonResource
    {
        return new LessonResource($this->lessonService->updateLesson($lesson, $request->validate($this->rules('sometimes')), $request->file('cover')));
    }

    public function destroy(Request $request, Lesson $lesson): Response
    {
        CourseGuard::requireNoDefaults($request->user(), $lesson->activities());
        CourseGuard::requireUnused($request->user(), CourseClass::whereHas('activities', fn ($activities) => $activities->where('lesson_id', $lesson->id)));
        $this->lessonService->deleteLesson($lesson);

        return response()->noContent();
    }

    private function rules(string $required): array
    {
        return [
            'title' => [$required, 'string', 'max:150'],
            'position' => ['sometimes', 'integer', 'min:1', 'max:1000'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];
    }
}

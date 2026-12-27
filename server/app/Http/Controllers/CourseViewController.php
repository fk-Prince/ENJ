<?php

namespace App\Http\Controllers;

use App\Guard\ActivityGuard;
use App\Guard\CourseGuard;
use App\Http\Resources\CourseViewResource;
use App\Models\Course;
use App\Service\CourseViewService;
use Illuminate\Http\Request;

class CourseViewController extends Controller
{
    public function __construct(private CourseViewService $courseViewService) {}

    /** The course page tells what was opened, and gets the latest activity of the class back. */
    public function store(Request $request, Course $course)
    {
        CourseGuard::requireView($request->user(), $course);
        $input = $request->validate(['activity_uuid' => ['nullable', 'uuid'], 'class_uuid' => ['nullable', 'uuid']]);
        $activity = isset($input['activity_uuid']) ? $course->activities()->where('uuid', $input['activity_uuid'])->firstOrFail() : null;

        if ($activity) {
            ActivityGuard::requireView($request->user(), $activity);
        }
        $this->courseViewService->record($request->user(), $course, $activity);

        // Admins and teachers say which class they look at. Students are in one class.
        $class = $course->classes()->visibleTo($request->user())->when($input['class_uuid'] ?? null, fn ($classes, $uuid) => $classes->where('uuid', $uuid))->first();

        return CourseViewResource::collection($this->courseViewService->latest($course, $class, $request->user()));
    }
}

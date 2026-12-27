<?php

namespace App\Http\Controllers;

use App\Guard\ClassGuard;
use App\Guard\SchoolGuard;
use App\Http\Resources\ClassResource;
use App\Http\Resources\UserResource;
use App\Models\Course;
use App\Models\CourseClass;
use App\Models\User;
use App\Service\ClassScheduleService;
use App\Service\ClassService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The classes of a course. Admins change them, and the whole office enrolls students. See routes/api.php and ClassGuard. */
class ClassController extends Controller
{
    private const YEARS = 'in:1,2,3,4,5,11,12';

    private const FIELDS = [
        'teacher_uuid' => ['nullable', 'uuid'],
        'term_uuid' => ['nullable', 'uuid'],
        'school_uuid' => ['nullable', 'uuid'],
        'max_students' => ['sometimes', 'nullable', 'numeric', 'integer', 'between:1,500'],
        // All of them, in school time. Left out: they stay as they are.
        'schedules' => ['sometimes', 'nullable', 'array', 'list', 'max:14'],
    ];

    /** The end follows from the units of the course, see ClassScheduleService. */
    private const TIMES = [
        'schedules.*.day' => ['required', 'integer', 'between:1,6'],
        'schedules.*.starts_at' => ['required', 'date_format:H:i'],
        'schedules.*.room_uuid' => ['nullable', 'uuid'],
    ];

    private const MESSAGES = [
        'schedules.max' => 'Add up to :max times.',
        'schedules.*.day' => 'Choose a day.',
        'schedules.*.starts_at' => 'Enter when it starts.',
        'schedules.*.room_uuid' => ClassScheduleService::WRONG_ROOM,
    ];

    public function __construct(private ClassService $classService) {}

    public function index(Request $request)
    {
        $input = $request->validate([
            'term' => ['nullable', 'uuid'],
            'school' => ['nullable', 'uuid'],
            'course' => ['nullable', 'uuid'],
            'teacher' => ['nullable', 'uuid'],
            'search' => ['nullable', 'string', 'max:100'],
            'without_teacher' => ['nullable', 'boolean'],
        ]);

        return ClassResource::collection($this->classService->listClass($request->user(), $input));
    }

    public function store(Request $request, Course $course): JsonResponse
    {
        $class = $this->classService->createClass($course, $this->input($request), $request->user());

        return (new ClassResource($class))->response()->setStatusCode(201);
    }

    public function update(Request $request, CourseClass $class): ClassResource
    {
        ClassGuard::requireManage($request->user(), $class);

        return new ClassResource($this->classService->updateClass($class, $this->input($request, $class), $request->user()));
    }

    /** Registrars change nothing else of a class. */
    public function updateSchedule(Request $request, CourseClass $class): ClassResource
    {
        SchoolGuard::requireCovers($request->user(), $class->school_id);
        $input = $request->validate(['schedules' => ['present', 'nullable', 'array', 'list', 'max:14'], ...self::TIMES], self::MESSAGES);

        return new ClassResource($this->classService->updateSchedule($class, $input['schedules'] ?? []));
    }

    /** For the button in the form. Null when nothing is free. */
    public function freeTime(Request $request, Course $course): JsonResponse
    {
        $uuid = $request->validate(['class_uuid' => ['nullable', 'uuid']])['class_uuid'] ?? null;
        $class = $uuid ? $course->classes()->where('uuid', $uuid)->firstOrFail() : null;
        if ($class) {
            SchoolGuard::requireCovers($request->user(), $class->school_id);
        }
        $input = $request->validate(['year' => ['nullable', 'integer', self::YEARS], ...self::FIELDS, ...self::TIMES], self::MESSAGES);

        return response()->json(['data' => $this->classService->freeTime($course, $class, $input, $request->user())?->time()]);
    }

    public function destroy(Request $request, CourseClass $class): Response
    {
        ClassGuard::requireManage($request->user(), $class);
        $this->classService->deleteClass($class);

        return response()->noContent();
    }

    public function students(Request $request, CourseClass $class)
    {
        ClassGuard::requireViewStudents($request->user(), $class);

        return UserResource::collection($this->classService->students($class));
    }

    public function enroll(Request $request, CourseClass $class): JsonResponse
    {
        SchoolGuard::requireCovers($request->user(), $class->school_id);
        $input = $request->validate([
            'student_uuids' => ['required', 'array', 'max:200'],
            'student_uuids.*' => ['uuid', 'distinct'],
        ]);

        return response()->json(['enrolled' => $this->classService->enroll($class, $input['student_uuids'])]);
    }

    public function unenroll(Request $request, CourseClass $class, User $student): Response
    {
        SchoolGuard::requireCovers($request->user(), $class->school_id);
        $this->classService->unenroll($class, $student);

        return response()->noContent();
    }

    private function input(Request $request, ?CourseClass $class = null): array
    {
        // The year is only for a new class. The class code is made from it, and stays.
        return $request->validate([...($class ? [] : ['year' => ['required', 'integer', self::YEARS]]), ...self::FIELDS, ...self::TIMES], self::MESSAGES);
    }
}

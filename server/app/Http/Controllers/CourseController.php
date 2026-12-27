<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Guard\CourseGuard;
use App\Http\Resources\ActivityResource;
use App\Http\Resources\ClassResource;
use App\Http\Resources\CourseResource;
use App\Http\Resources\LessonResource;
use App\Models\Course;
use App\Models\CourseClass;
use App\Service\ClassService;
use App\Service\CourseService;
use App\Service\QuizService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class CourseController extends Controller
{
    /** Also for the courses that come with a new program. */
    public const UNITS = ['numeric', 'between:0.5,9.5', 'multiple_of:0.5'];

    public const UNIT_MESSAGES = ['units.multiple_of' => self::HALVES, 'courses.*.units.multiple_of' => self::HALVES];

    private const HALVES = 'Use whole or half units, like 3 or 1.5.';

    private const MESSAGES = [
        ...self::UNIT_MESSAGES,
        'programs.required' => 'Choose at least one program.',
        'programs.*.exists' => 'This program is inactive or gone. Choose another one.',
        'prerequisite_uuids.*.exists' => 'This course is inactive or gone. Choose another one.',
        'prerequisite_uuids.*.not_in' => "A course can't come before itself.",
    ];

    public function __construct(private CourseService $courseService, private ClassService $classService, private QuizService $quizService) {}

    public function index(Request $request)
    {
        $input = $request->validate([
            'status' => ['nullable', Rule::in(['enrolled', 'completed'])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        return CourseResource::collection($this->courseService->listCourse($request->user(), $input['status'] ?? null, $input['search'] ?? null));
    }

    public function show(Request $request, Course $course): JsonResponse
    {
        CourseGuard::requireView($request->user(), $course);
        $user = $request->user();
        $this->quizService->submitExpired($course, $user->hasRole(UserRole::Student) ? $user : null);
        $details = $this->courseService->details($course, $user);
        // The class people look at. Links have only the end of its uuid.
        $asked = $request->string('class')->toString();
        $class = $details->classes->first(fn (CourseClass $class) => $asked !== '' && str_ends_with($class->uuid, $asked)) ?? $details->classes->first();
        if ($class && CourseGuard::canManage($user, $course)) {
            $class->setAttribute('progress', $this->classService->progress($class));
        } elseif ($class) {
            // Older classes and closed terms are only there to look at.
            $class->setAttribute('can_work', $class->term->is_open && $class->is($details->classes->first()));
        }

        return response()->json(['data' => [
            ...(new CourseResource($details))->resolve($request),
            'lessons' => LessonResource::collection($details->lessons)->resolve($request),
            'class' => $class ? (new ClassResource($class))->resolve($request) : null,
            'enrolled_at' => $class ? $this->courseService->enrolledAt($class, $user) : null,
            'activities' => ActivityResource::collection($this->courseService->activities($course, $class, $user))->resolve($request),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $course = $this->courseService->createCourse($request->validate($this->rules('required'), self::MESSAGES), $request->file('cover'));

        return (new CourseResource($course))->response()->setStatusCode(201);
    }

    public function update(Request $request, Course $course): CourseResource
    {
        return new CourseResource($this->courseService->updateCourse($course, $request->validate($this->rules('sometimes', $course), self::MESSAGES), $request->file('cover')));
    }

    public function destroy(Request $request, Course $course): Response
    {
        CourseGuard::requireNoDefaults($request->user(), $course->activities());
        CourseGuard::requireUnused($request->user(), $course->classes());
        $this->courseService->deleteCourse($course);

        return response()->noContent();
    }

    private function rules(string $required, ?Course $course = null): array
    {
        return [
            'code' => [$required, 'string', 'max:30', Rule::unique('courses')->ignore($course)],
            'title' => [$required, 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
            'programs' => [$required, 'required', 'array', 'max:100'],
            // Inactive ones can stay, but not be added.
            'programs.*' => ['bail', 'uuid', 'distinct', Rule::exists('programs', 'uuid')->where(fn ($programs) => $programs
                ->where(fn ($either) => $either->where('is_active', true)->orWhereIn('id', $course?->programs()->pluck('programs.id') ?? [])))],
            'units' => ['bail', 'sometimes', 'required', ...self::UNITS],
            // Courses to pass first. Circles are refused in CourseService.
            'prerequisite_uuids' => ['sometimes', 'nullable', 'array', 'max:20'],
            'prerequisite_uuids.*' => ['bail', 'required', 'uuid', 'distinct', Rule::notIn([$course?->uuid]), Rule::exists('courses', 'uuid')->where(fn ($courses) => $courses
                ->where(fn ($either) => $either->where('is_active', true)->orWhereIn('id', $course?->prerequisites()->pluck('courses.id') ?? [])))],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ];
    }
}

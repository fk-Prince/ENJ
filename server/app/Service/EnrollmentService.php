<?php

namespace App\Service;

use App\Enums\UserRole;
use App\Guard\SchoolGuard;
use App\Models\Course;
use App\Models\CourseClass;
use App\Models\Term;
use App\Models\User;
use App\Repository\ClassRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Puts many students in many classes at once. */
class EnrollmentService
{
    public function __construct(
        private ClassRepository $classRepository,
        private NotificationService $notificationService,
        private ClassPlaceService $classPlaceService,
        private ClassScheduleService $classScheduleService,
    ) {}

    /**
     * Active students with the classes they have in one term: the newest open one, unless another is chosen.
     *
     * @param  array{term?: ?string, school?: ?string, search?: ?string, level?: ?string, year_level?: ?int, group?: ?string, without?: ?bool}  $filters
     */
    public function listStudent(User $office, array $filters): LengthAwarePaginator
    {
        $term = isset($filters['term']) ? Term::where('uuid', $filters['term'])->firstOrFail() : Term::current();
        $student = fn (string $field) => fn ($query, $value) => $query->whereHas('student', fn ($details) => $details->where($field, $value));

        return User::managedBy($office)->withRole(UserRole::Student)->where('is_active', true)
            ->search($filters['search'] ?? null, withNumber: true)
            ->with(['student.school', 'classes' => fn ($classes) => $classes->where('classes.term_id', $term?->id)->with('course')->orderBy(Course::select('title')->whereColumn('courses.id', 'classes.course_id'))])
            ->when($filters['level'] ?? null, $student('level'))
            ->when($filters['year_level'] ?? null, $student('year_level'))
            ->when($filters['school'] ?? null, fn ($query, $uuid) => $query->whereHas('student.school', fn ($school) => $school->where('uuid', $uuid)))
            ->when($filters['group'] ?? null, fn ($query, $uuid) => $query->whereHas('groups', fn ($group) => $group->where('uuid', $uuid)))
            ->when($term && ($filters['without'] ?? false), fn ($query) => $query->withoutClassIn($term))
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->paginate(100);
    }

    /** @return array{enrolled: int, moved: int} */
    public function enroll(User $by, array $studentUuids, array $classUuids): array
    {
        $classes = CourseClass::whereIn('uuid', $classUuids)->with('course')->get();
        $classes->each(fn (CourseClass $class) => SchoolGuard::requireCovers($by, $class->school_id));
        $problem = match (true) {
            $classes->count() !== count($classUuids) => 'Some of these classes are not there anymore. Choose them again.',
            $classes->unique('term_id')->count() > 1 => 'Choose classes of one term.',
            ! $classes->first()->term->is_open => "{$classes->first()->term->name} is closed. Choose classes of an open term.",
            $classes->unique('course_id')->count() < $classes->count() => 'Choose only one class of each course.',
            $classes->unique('school_id')->count() > 1 => 'Choose classes of one school.',
            User::whereIn('uuid', $studentUuids)->whereHas('student', fn ($student) => $student->whereNot('school_id', $classes->first()->school_id))->exists() => 'Choose classes and students of the same school.',
            default => null,
        };
        if ($problem) {
            throw ValidationException::withMessages(['class_uuids' => $problem]);
        }

        return $this->placeWithinMaximum($classes, $studentUuids, 'class_uuids');
    }

    /**
     * The same as place(), unless the classes of a course have no places left for them.
     *
     * @param  Collection<int, CourseClass>  $classes
     * @param  string  $field  What the error is about.
     * @return array{enrolled: int, moved: int}
     */
    public function placeWithinMaximum(Collection $classes, array $studentUuids, string $field): array
    {
        return DB::transaction(function () use ($classes, $studentUuids, $field) {
            $ids = User::whereIn('uuid', $studentUuids)->whereHas('student')->pluck('id');
            $this->classScheduleService->chooseMissing($classes, $ids);
            if ($problems = $this->classPlaceService->studentProblems($classes, $ids)) {
                throw ValidationException::withMessages([$field => $problems]);
            }

            return $this->place($classes, $studentUuids);
        });
    }

    /**
     * Only the students are checked here, not whether there are places left. The classes must be open, of one school, and each of another course.
     *
     * @param  Collection<int, CourseClass>  $classes
     * @return array{enrolled: int, moved: int} Moved: from another class of the same course.
     */
    public function place(Collection $classes, array $studentUuids): array
    {
        $schoolId = $classes->first()->school_id;
        $ids = User::whereIn('uuid', $studentUuids)->whereHas('student', fn ($student) => $student->where('school_id', $schoolId))->pluck('id');
        if ($ids->count() !== count($studentUuids)) {
            throw ValidationException::withMessages(['student_uuids' => 'Some of these accounts are not students of this school.']);
        }

        $new = $this->classRepository->enrollInAll($classes, $ids);
        foreach ($classes as $class) {
            $this->notificationService->send($new->where('class_id', $class->id)->pluck('student_id'), "You are now in class {$class->code} of {$class->course->title}");
        }
        $moved = $new->where('is_moved', true)->count();

        return ['enrolled' => $new->count() - $moved, 'moved' => $moved];
    }
}

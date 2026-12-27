<?php

namespace App\Service;

use App\Enums\UserRole;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\CourseClass;
use App\Models\Submission;
use App\Models\User;
use App\Repository\ClassRepository;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClassService
{
    public function __construct(
        private ClassRepository $classRepository,
        private ClassScheduleService $classScheduleService,
        private EnrollmentService $enrollmentService,
        private SchoolService $schoolService,
        private TermService $termService,
    ) {}

    /**
     * For the admin area: of every course, the newest term first.
     *
     * @param  array{term?: ?string, school?: ?string, course?: ?string, search?: ?string, without_teacher?: ?bool}  $filters
     */
    public function listClass(User $user, array $filters): LengthAwarePaginator
    {
        $query = CourseClass::visibleTo($user)->with(['course', 'teacher', 'school', 'schedules'])->withCount('students');
        foreach (['term', 'school', 'course', 'teacher'] as $name) {
            $query->when($filters[$name] ?? null, fn ($classes, $uuid) => $classes->whereHas($name, fn ($either) => $either->where('uuid', $uuid)));
        }

        return $query
            ->when($filters['without_teacher'] ?? false, fn ($classes) => $classes->whereNull('teacher_id'))
            ->when($filters['search'] ?? null, function ($classes, $search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $classes->where(fn ($any) => $any->whereLike('classes.code', $like)
                    ->orWhereHas('course', fn ($course) => $course->where(fn ($either) => $either->whereLike('title', $like)->orWhereLike('code', $like)))
                    ->orWhereHas('teacher', fn ($teacher) => $teacher->search($search)));
            })
            ->newestTermFirst()
            ->orderBy(Course::select('title')->whereColumn('courses.id', 'classes.course_id'))->orderBy('classes.code')->orderBy('classes.id')
            ->paginate(100);
    }

    public function students(CourseClass $class): Collection
    {
        return $class->students()->with('student.school')->orderBy('last_name')->orderBy('first_name')->get();
    }

    /** It goes in the newest open term, unless another is chosen. */
    public function createClass(Course $course, array $data, User $user): CourseClass
    {
        $class = new CourseClass(['course_id' => $course->id]);

        return $this->save($class, $data, fn () => $this->classRepository->create($this->prepare($class, $data, $user)));
    }

    public function updateClass(CourseClass $class, array $data, User $user): CourseClass
    {
        return $this->save($class, $data, fn () => $this->classRepository->update($class->refresh(), $this->prepare($class, $data, $user)));
    }

    /** Only when and where it meets: also registrars change that. */
    public function updateSchedule(CourseClass $class, array $schedules): CourseClass
    {
        $this->requireOpen($class);

        return $this->save($class, ['schedules' => $schedules], fn () => $class->refresh());
    }

    /** A time that would be free for a class as it is in the form now, new or not. Nothing is saved. */
    public function freeTime(Course $course, ?CourseClass $class, array $data, User $user): ?ClassSchedule
    {
        $class ??= new CourseClass(['course_id' => $course->id]);
        // Without a year yet, no section has the code that comes out of this.
        $class->fill($this->prepare($class, ['year' => null, ...$data], $user))->setRelation('course', $course)->load('term');
        $this->requireOpen($class);

        return $this->classScheduleService->freeTime($class, $data['schedules'] ?? null);
    }

    /** Only an empty class, so no student loses the course by one click. The sections stay in the course. */
    public function deleteClass(CourseClass $class): void
    {
        abort_if($class->students()->exists(), 422, 'This class still has students. Move them to another class or remove them first.');

        DB::transaction(function () use ($class) {
            $this->classRepository->release(collect([$class->id]));
            $this->classRepository->delete($class);
        });
    }

    /**
     * @param  array<string>  $studentUuids
     * @return int How many are new in this class.
     */
    public function enroll(CourseClass $class, array $studentUuids): int
    {
        $this->requireOpen($class);

        return array_sum($this->enrollmentService->placeWithinMaximum(collect([$class]), $studentUuids, 'student_uuids'));
    }

    public function unenroll(CourseClass $class, User $student): void
    {
        $this->requireOpen($class);
        $this->classRepository->unenroll($class, $student);
    }

    /** How much of everything that is given the class has done, in percent. Null without students or sections. */
    public function progress(CourseClass $class): ?int
    {
        $given = $class->activities()->wherePivotNotNull('given_at')->pluck('activities.id');
        $students = $class->students()->pluck('users.id');
        if ($given->isEmpty() || $students->isEmpty()) {
            return null;
        }
        $handedIn = Submission::whereIn('activity_id', $given)->whereIn('student_id', $students)->where('term_id', $class->term_id)->select('activity_id', 'student_id')->toBase();
        $done = DB::table('activity_completions')->whereIn('activity_id', $given)->whereIn('student_id', $students)->where('term_id', $class->term_id)->select('activity_id', 'student_id')->union($handedIn);

        return (int) round(DB::query()->fromSub($done, 'done')->count() / ($given->count() * $students->count()) * 100);
    }

    /**
     * The class together with the times it meets, if those were sent.
     *
     * @param  Closure(): CourseClass  $save
     */
    private function save(CourseClass $class, array $data, Closure $save): CourseClass
    {
        return DB::transaction(function () use ($class, $data, $save) {
            // One class of a course at a time: two new ones don't get the same letter, and the units can't change in between.
            // This lock lets others enroll students in the course meanwhile.
            Course::whereKey($class->course_id)->lock('for no key update')->first();
            $schedules = array_key_exists('schedules', $data) ? $data['schedules'] ?? [] : null;
            $rooms = $this->classScheduleService->lockRooms($class, $schedules ?? []);
            $class = $save()->load(['course', 'term']);
            $this->classScheduleService->save($class, $schedules, $rooms);
            if ($class->wasRecentlyCreated) {
                $this->classScheduleService->chooseMissing(collect([$class]));
            }

            return $class;
        })->load(['teacher', 'school', 'schedules']);
    }

    private function requireOpen(CourseClass $class): void
    {
        abort_unless($class->term->is_open, 422, "{$class->term->name} is closed, so its classes can't change anymore.");
    }

    /** Checks the term, school and teacher together, because they depend on each other. Call it in a transaction. */
    private function prepare(CourseClass $class, array $data, User $user): array
    {
        $fresh = clone $class;
        $termUuid = $data['term_uuid'] ?? null;
        if (! $class->exists || ($termUuid && $termUuid !== $class->term->uuid)) {
            $fresh->term_id = $this->termService->openTerm($termUuid)->id;
        }
        if (! $class->exists || isset($data['school_uuid'])) {
            $fresh->school_id = $this->schoolService->idFor($user, $data['school_uuid'] ?? null);
        }
        foreach (['term_id' => 'term', 'school_id' => 'school'] as $key => $name) {
            if ($class->exists && $fresh->isDirty($key) && $class->students()->exists()) {
                throw ValidationException::withMessages(["{$name}_uuid" => "This class has students, so its {$name} can't change."]);
            }
        }
        // Empty is no maximum, unless the class has a room, see ClassScheduleService.
        if (array_key_exists('max_students', $data)) {
            $fresh->max_students = $data['max_students'];
        }
        $before = $class->exists ? $class->teacher?->uuid : null;
        // Sent but empty: the class has no teacher (yet).
        $uuid = array_key_exists('teacher_uuid', $data) ? $data['teacher_uuid'] : $before;
        // In the same school, saving without choosing someone else keeps the teacher, whatever their role is now.
        if ($uuid !== $before || $fresh->isDirty('school_id')) {
            $fresh->teacher_id = $uuid === null ? null : $this->teacherId($uuid, $fresh->school_id);
            if ($uuid !== null && $fresh->teacher_id === null && isset($data['teacher_uuid'])) {
                throw ValidationException::withMessages(['teacher_uuid' => 'Choose a teacher of this school.']);
            }
        }
        // In another term or school the letter may be taken, the year stays.
        if ($fresh->isDirty(['course_id', 'term_id', 'school_id'])) {
            $fresh->code = $this->nextCode($fresh, $class->exists ? (int) $class->code : (int) $data['year']);
        }

        return $fresh->only($fresh->getFillable());
    }

    /** Null when this person doesn't teach at this school. */
    private function teacherId(string $uuid, int $schoolId): ?int
    {
        return User::where('uuid', $uuid)->whereHas('personel', fn ($personel) => $personel
            ->where('role', UserRole::Teacher)->whereHas('schools', fn ($school) => $school->whereKey($schoolId)))->value('id');
    }

    /** The year and the first letter that is free: 4A, then 4B. The course is locked, see save(). */
    private function nextCode(CourseClass $class, int $year): string
    {
        $taken = CourseClass::where($class->only(['course_id', 'term_id', 'school_id']))->pluck('code')->all();
        $free = array_diff(array_map(fn (string $letter) => $year.$letter, range('A', 'Z')), $taken);

        return array_shift($free) ?? throw ValidationException::withMessages(['year' => 'This course already has 26 classes of this year in this term. Remove one first.']);
    }
}

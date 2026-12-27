<?php

namespace App\Service;

use App\Enums\AcademicStatus;
use App\Enums\EnrollmentStatus;
use App\Guard\TermEnrollmentGuard;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\CourseClass;
use App\Models\CreditedSubject;
use App\Models\Term;
use App\Models\TermEnrollment;
use App\Models\User;
use App\Repository\ClassRepository;
use App\Repository\SubjectResultRepository;
use App\Repository\TermEnrollmentRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Step 4 of an enrollment: which classes the student gets, and whether they can take them. */
class EnrollmentSubjectService
{
    private const STEP = 4;

    public function __construct(
        private TermEnrollmentRepository $termEnrollmentRepository,
        private ClassRepository $classRepository,
        private SubjectResultRepository $subjectResultRepository,
        private ClassPlaceService $classPlaceService,
        private ClassScheduleService $classScheduleService,
        private EnrollmentService $enrollmentService,
    ) {}

    /** @return array<string> What a class needs loaded for choices(). */
    public function choiceWith(): array
    {
        return ['course.prerequisites', 'teacher', 'schedules'];
    }

    /**
     * Classes that can be chosen, as the website gets them.
     *
     * @param  Collection<int, CourseClass>  $classes
     * @param  Collection<int, int>|null  $taken  When it is known already, see ClassPlaceService.
     */
    public function choices(TermEnrollment $enrollment, Collection $classes, ?Collection $taken = null): array
    {
        $taken ??= $this->classPlaceService->taken($classes, $enrollment);

        return $classes->toBase()->map(fn (CourseClass $class) => $this->choice($class, $taken))->values()->all();
    }

    /** @param  Collection<int, int>  $taken */
    private function choice(CourseClass $class, Collection $taken): array
    {
        return [
            ...$class->only(['uuid', 'code']),
            'course' => [
                ...$class->course->only(['uuid', 'code', 'title', 'units']),
                'prerequisites' => $class->course->prerequisites->map->only(['uuid', 'code', 'title'])->all(),
            ],
            'teacher' => $class->teacher?->name,
            'schedules' => $class->schedules->map->time()->all(),
            'taken' => $taken[$class->id],
            'max_students' => $class->max_students,
            'is_full' => $this->classPlaceService->isFull($class, $taken),
        ];
    }

    /**
     * Why these classes are not fine together for this student.
     *
     * @param  Collection<int, CourseClass>  $classes
     * @return array<array{kind: string, text: string, class_uuids: array<string>}>
     */
    public function problems(TermEnrollment $enrollment, Collection $classes): array
    {
        if ($classes->isEmpty()) {
            return [];
        }
        $enrollment->loadMissing(['program', 'term']);
        $classes = EloquentCollection::make($classes->all())->loadMissing($this->choiceWith());

        return [
            ...$this->courseProblems($enrollment, $classes),
            ...$this->scheduleProblems($classes),
            ...$this->unitProblems($enrollment, $classes),
        ];
    }

    /** Refuses to go on with an enrollment without good subjects. */
    public function requireFine(TermEnrollment $enrollment): void
    {
        $classes = $enrollment->classes()->with($this->choiceWith())->get();
        $refuse = fn (string|array $why) => throw ValidationException::withMessages(['subjects' => $why]);
        if ($classes->isEmpty()) {
            $refuse('Choose the subjects.');
        }
        // Without a status, a chosen class was removed, see ClassRepository::release.
        if (! $enrollment->academic_status) {
            $refuse('A class that was chosen is gone. Choose the subjects again.');
        }
        $fitting = $this->available($enrollment)->whereKey($classes->modelKeys())->pluck('classes.id')->all();
        if ($gone = $classes->except($fitting)->first()) {
            $refuse("{$this->name($gone)} can't be chosen anymore. Choose the subjects again.");
        }
        if (! $enrollment->override_reason && $problems = $this->problems($enrollment, $classes)) {
            $refuse(array_column($problems, 'text'));
        }
    }

    /** Only until it is submitted: from then on it has its places. Call it in a transaction. */
    public function requirePlaces(TermEnrollment $enrollment): void
    {
        if ($problems = $this->classPlaceService->enrollmentProblems($enrollment->classes()->with('course')->get(), $enrollment)) {
            throw ValidationException::withMessages(['subjects' => $problems]);
        }
    }

    /** Everything to choose from. */
    public function options(TermEnrollment $enrollment): array
    {
        $enrollment->loadMissing(['program', 'term']);
        $classes = $this->available($enrollment)->with($this->choiceWith())
            ->orderBy(Course::select('title')->whereColumn('courses.id', 'classes.course_id'))->orderBy('classes.code')->orderBy('classes.id')->get();
        $taken = $this->classPlaceService->taken($classes, $enrollment);
        // Of each course, the classes with places first.
        $classes = $classes->groupBy('course_id')->flatMap(fn (Collection $ofCourse) => $ofCourse->sortBy(fn (CourseClass $class) => $this->classPlaceService->isFull($class, $taken)));
        $full = $classes->groupBy('course_id')->filter(fn (Collection $ofCourse) => $this->classPlaceService->left($ofCourse, $taken) === 0)->keys()
            ->diff($this->classPlaceService->coursesWithPlace($enrollment));
        $earlier = $this->earlier($enrollment);

        return [
            'sections' => $classes->filter(fn (CourseClass $class) => $this->isSectionFor($enrollment, $class->code))
                ->groupBy('code')->sortKeys(SORT_NATURAL)
                ->map(fn (Collection $section) => [
                    'code' => $section->first()->code, 'units' => $this->units($section), 'class_uuids' => $section->pluck('uuid')->all(),
                    ...$this->places($section, $taken),
                ])->sortBy('is_full')->values()->all(),
            'classes' => $this->choices($enrollment, $classes, $taken),
            'courses' => $enrollment->program->courses()->where('is_active', true)->orderBy('title')->get()
                ->toBase()->map(fn (Course $course) => [...$course->only(['uuid', 'code', 'title', 'units']), 'is_full' => $full->contains($course->id)])->all(),
            'max_units' => $enrollment->program->max_units,
            'suggestion' => $this->suggestion($enrollment, $earlier),
            'earlier' => $earlier->toBase()->map(fn (CourseClass $class) => [
                'course' => $class->course->only(['uuid', 'code', 'title']), 'term' => $class->term->only(['uuid', 'name']), 'result' => $class->result,
            ])->all(),
        ];
    }

    /**
     * While someone is choosing.
     *
     * @param  array<string>  $classUuids
     */
    public function check(TermEnrollment $enrollment, array $classUuids): array
    {
        $classes = $this->chosen($enrollment, $classUuids);

        return ['units' => $this->units($classes), 'problems' => $this->problems($enrollment, $classes)];
    }

    /** @param  array{academic_status: string, section?: ?string, class_uuids?: ?array<string>, override_reason?: ?string}  $data */
    public function choose(TermEnrollment $enrollment, array $data, User $by): TermEnrollment
    {
        return DB::transaction(function () use ($enrollment, $data, $by) {
            // Read again and locked: it may have been submitted a moment ago.
            $enrollment = TermEnrollment::whereKey($enrollment->id)->with(['program', 'term'])->lockForUpdate()->firstOrFail();
            TermEnrollmentGuard::requireChange($by, $enrollment);
            abort_unless($enrollment->term->is_open, 422, "{$enrollment->term->name} is closed. Choose an open term in the first step.");

            $isRegular = $data['academic_status'] === AcademicStatus::Regular->value;
            $classes = $isRegular ? $this->section($enrollment, $data['section']) : $this->chosen($enrollment, $data['class_uuids']);
            $this->classScheduleService->chooseMissing($classes, $enrollment);
            // No reason helps against this.
            if ($full = $this->classPlaceService->enrollmentProblems($classes, $enrollment)) {
                throw ValidationException::withMessages([$isRegular ? 'section' : 'class_uuids' => $full]);
            }
            $problems = $this->problems($enrollment, $classes);
            $reason = $data['override_reason'] ?? null;
            if ($problems && ! $reason) {
                throw ValidationException::withMessages(['override_reason' => 'Choose other subjects, or enter why this is allowed.']);
            }
            $this->classRepository->choose($enrollment, $classes);

            return $this->termEnrollmentRepository->update($enrollment, [
                'academic_status' => $data['academic_status'],
                'section' => $isRegular ? $classes->first()->code : null,
                'override_reason' => $problems ? $reason : null,
                'step' => max($enrollment->step, self::STEP),
            ]);
        });
    }

    /** For the student: the courses of the program they are in now, and how far they are. Without an enrollment there is no program. */
    public function curriculum(User $student): array
    {
        $enrollment = TermEnrollment::ownedBy($student)->with('program')->orderByDesc(Term::select('starts_on')->whereColumn('terms.id', 'term_enrollments.term_id'))->orderByDesc('id')->first();
        if (! $enrollment) {
            return ['program' => null, 'units' => null, 'courses' => []];
        }
        $had = DB::table('enrollments')->where('enrollments.student_id', $student->id)
            ->leftJoin('subject_results', fn ($join) => $join->on('subject_results.student_id', '=', 'enrollments.student_id')
                ->on('subject_results.course_id', '=', 'enrollments.course_id')->on('subject_results.term_id', '=', 'enrollments.term_id'))
            ->get(['enrollments.course_id', 'subject_results.result']);
        $done = $had->where('result', 'passed')->pluck('course_id')->concat($this->creditedCourses($enrollment));
        // Also a course of an earlier term, until the school recorded how it ended.
        $now = $had->whereNull('result')->pluck('course_id');
        $failed = $had->where('result', 'failed')->pluck('course_id');
        $courses = $enrollment->program->courses()->with('prerequisites')->get()->toBase()->map(fn (Course $course) => [
            'course' => $course,
            'status' => match (true) {
                $done->contains($course->id) => 'taken',
                $now->contains($course->id) => 'in_progress',
                $failed->contains($course->id) => 'failed',
                default => 'not_taken',
            },
        ])->filter(fn (array $row) => $row['course']->is_active || $row['status'] !== 'not_taken');
        $units = fn (Collection $rows) => (float) $rows->sum(fn (array $row) => $row['course']->units);
        $taken = $units($courses->where('status', 'taken'));

        return [
            'program' => $enrollment->program->only(['name', 'code', 'level', 'years']),
            'units' => ['required' => $units($courses), 'taken' => $taken, 'needed' => $units($courses) - $taken],
            'courses' => $courses->map(fn (array $row) => [
                ...$row['course']->only(['uuid', 'code', 'title', 'units']),
                'prerequisites' => $row['course']->prerequisites->pluck('title')->all(),
                'status' => $row['status'],
            ])->sortBy('title', SORT_NATURAL | SORT_FLAG_CASE)->values()->all(),
        ];
    }

    /**
     * For a student who is enrolled: the other classes of the course of this one, those with places first.
     *
     * @return array<array> Each also says with what it overlaps, or null.
     */
    public function others(TermEnrollment $enrollment, CourseClass $current): array
    {
        $this->requireIn($enrollment, $current);
        $classes = $this->sameCourse($enrollment, $current)->with($this->choiceWith())->orderBy('classes.code')->get();
        $taken = $this->classPlaceService->taken($classes, $enrollment);
        $rest = $this->rest($enrollment, $current);

        return $classes->toBase()->map(fn (CourseClass $class) => [...$this->choice($class, $taken), 'overlaps' => $this->overlapsWith($class, $rest)])
            ->sortBy('is_full')->values()->all();
    }

    /** Someone who is enrolled goes to another class of the same course. That needs no new place. */
    public function changeClass(TermEnrollment $enrollment, CourseClass $current, string $classUuid, User $by): TermEnrollment
    {
        return DB::transaction(function () use ($enrollment, $current, $classUuid, $by) {
            // Two changes for one student wait for each other, so both can't end up at the same time.
            $enrollment = TermEnrollment::whereKey($enrollment->id)->with(['term', 'student.student'])->lockForUpdate()->firstOrFail();
            TermEnrollmentGuard::requireStatus($by, $enrollment, EnrollmentStatus::Enrolled);
            abort_unless($enrollment->term->is_open, 422, "{$enrollment->term->name} is closed, so its classes can't change anymore.");
            $this->requireIn($enrollment, $current);
            $refuse = fn (string $why) => throw ValidationException::withMessages(['class_uuid' => $why]);
            if ($enrollment->student->student->school_id !== $enrollment->school_id) {
                $refuse("{$enrollment->student->name} is at another school now. Change their classes there.");
            }
            $class = $this->sameCourse($enrollment, $current)->where('classes.uuid', $classUuid)->with('course')->first()
                ?? $refuse('Choose another class of this course from the list.');

            $this->classScheduleService->chooseMissing(collect([$class]), collect([$enrollment->student_id]));
            if ($overlap = $this->overlapsWith($class->load('schedules'), $this->rest($enrollment, $class))) {
                $refuse($overlap);
            }
            $this->enrollmentService->place(collect([$class]), [$enrollment->student->uuid]);

            return $enrollment;
        });
    }

    /** How a subject of another term ended. Null: not known. */
    public function recordResult(TermEnrollment $enrollment, string $courseUuid, string $termUuid, ?string $result, User $by): void
    {
        $class = $this->earlier($enrollment)->first(fn (CourseClass $class) => $class->course->uuid === strtolower($courseUuid) && $class->term->uuid === strtolower($termUuid))
            ?? throw ValidationException::withMessages(['course_uuid' => 'This student had no class of this course in that term.']);

        $this->subjectResultRepository->record($enrollment->student_id, $class, $result, $by);
    }

    /** Also when it was changed somewhere else a moment ago. */
    private function requireIn(TermEnrollment $enrollment, CourseClass $class): void
    {
        abort_unless($enrollment->status === EnrollmentStatus::Enrolled && $class->term_id === $enrollment->term_id && $class->students()->whereKey($enrollment->student_id)->exists(),
            409, "This student isn't in that class anymore. Load the page again.");
    }

    /** The other classes of its course, at the school and in the term of the enrollment. */
    private function sameCourse(TermEnrollment $enrollment, CourseClass $class): Builder
    {
        return CourseClass::query()->where('classes.school_id', $enrollment->school_id)->where('classes.term_id', $enrollment->term_id)
            ->where('classes.course_id', $class->course_id)->whereKeyNot($class->id);
    }

    /** @return EloquentCollection<int, CourseClass> What the student has this term besides this course. */
    private function rest(TermEnrollment $enrollment, CourseClass $class): EloquentCollection
    {
        return CourseClass::query()->where('classes.term_id', $enrollment->term_id)->whereNot('classes.course_id', $class->course_id)
            ->whereHas('students', fn ($students) => $students->whereKey($enrollment->student_id))->with(['course', 'schedules'])->orderBy('classes.id')->get();
    }

    /** @param  Collection<int, CourseClass>  $others */
    private function overlapsWith(CourseClass $class, Collection $others): ?string
    {
        return $others->toBase()->map(fn (CourseClass $other) => $this->overlap($class, $other))->filter()->join(' ') ?: null;
    }

    /** Classes of the program's courses, at the school and in the term of the enrollment. */
    private function available(TermEnrollment $enrollment): Builder
    {
        return CourseClass::query()->where('classes.school_id', $enrollment->school_id)->where('classes.term_id', $enrollment->term_id)
            ->whereHas('course', fn ($course) => $course->where('is_active', true)->whereHas('programs', fn ($program) => $program->whereKey($enrollment->program_id)));
    }

    /**
     * @param  array<string>  $uuids
     * @return EloquentCollection<int, CourseClass>
     */
    private function chosen(TermEnrollment $enrollment, array $uuids): EloquentCollection
    {
        $classes = $this->available($enrollment)->whereIn('uuid', $uuids)->with($this->choiceWith())->orderBy('classes.id')->get();
        $problem = match (true) {
            $classes->count() !== count($uuids) => "Some of these classes can't be chosen anymore. Choose them again.",
            $classes->unique('course_id')->count() < $classes->count() => 'Choose only one class of each course.',
            default => null,
        };

        return $problem ? throw ValidationException::withMessages(['class_uuids' => $problem]) : $classes;
    }

    /** @return EloquentCollection<int, CourseClass> */
    private function section(TermEnrollment $enrollment, string $code): EloquentCollection
    {
        $classes = $this->isSectionFor($enrollment, $code)
            ? $this->available($enrollment)->where('classes.code', $code)->with($this->choiceWith())->orderBy('classes.id')->get()
            : new EloquentCollection;

        return $classes->isEmpty() ? throw ValidationException::withMessages(['section' => 'Choose a section from the list.']) : $classes;
    }

    /**
     * A section is as full as the fullest of its classes.
     *
     * @param  Collection<int, CourseClass>  $section
     * @param  Collection<int, int>  $taken
     * @return array{is_full: bool, places: ?int}
     */
    private function places(Collection $section, Collection $taken): array
    {
        $places = $section->toBase()->map(fn (CourseClass $class) => $this->classPlaceService->left(collect([$class]), $taken))->reject(fn (?int $left) => $left === null)->min();

        return ['is_full' => $places === 0, 'places' => $places];
    }

    /** 1A is for the first year. Programs without years can have any. */
    private function isSectionFor(TermEnrollment $enrollment, string $code): bool
    {
        return $enrollment->year_level === null || (int) $code === $enrollment->year_level;
    }

    /**
     * The classes this student had here in other terms, the newest first. Each has its result, or null.
     *
     * @return EloquentCollection<int, CourseClass>
     */
    private function earlier(TermEnrollment $enrollment): EloquentCollection
    {
        if (! $enrollment->student_id) {
            return new EloquentCollection;
        }

        return CourseClass::query()->select(['classes.*', 'subject_results.result'])
            ->join('enrollments', 'enrollments.class_id', '=', 'classes.id')
            ->leftJoin('subject_results', fn ($join) => $join->on('subject_results.student_id', '=', 'enrollments.student_id')
                ->on('subject_results.course_id', '=', 'enrollments.course_id')->on('subject_results.term_id', '=', 'enrollments.term_id'))
            ->where('enrollments.student_id', $enrollment->student_id)->where('enrollments.term_id', '!=', $enrollment->term_id)
            ->with('course')->newestTermFirst()
            ->orderBy(Course::select('title')->whereColumn('courses.id', 'classes.course_id'))->get();
    }

    /** @return Collection<int, int> The courses that count because of another school, in this enrollment or an earlier one of the student. */
    private function creditedCourses(TermEnrollment $enrollment): Collection
    {
        return CreditedSubject::where('term_enrollment_id', $enrollment->id)
            ->when($enrollment->student_id, fn ($credits, $studentId) => $credits->orWhereHas('enrollment', fn ($other) => $other
                ->where('student_id', $studentId)->where('status', EnrollmentStatus::Enrolled)))
            ->distinct()->pluck('course_id');
    }

    /**
     * Failed or credited subjects usually mean someone doesn't follow a whole section. The registrar decides.
     *
     * @param  Collection<int, CourseClass>  $earlier
     */
    private function suggestion(TermEnrollment $enrollment, Collection $earlier): array
    {
        $credited = $this->creditedCourses($enrollment);
        $done = $earlier->where('result', 'passed')->pluck('course_id')->concat($credited);
        $reasons = $earlier->toBase()->where('result', 'failed')->whereNotIn('course_id', $done)->unique('course_id')
            ->map(fn (CourseClass $class) => "Failed {$class->course->title} in {$class->term->name}.")->values()->all();
        if ($credited->isNotEmpty()) {
            $reasons[] = $credited->count() === 1 ? '1 subject of another school is credited.' : "{$credited->count()} subjects of another school are credited.";
        }

        return ['status' => $reasons ? AcademicStatus::Irregular : AcademicStatus::Regular, 'reasons' => $reasons];
    }

    /** What was passed already, or needs something else first. A prerequisite in the same term is too late. */
    private function courseProblems(TermEnrollment $enrollment, Collection $classes): array
    {
        $earlier = $this->earlier($enrollment);
        $passed = $earlier->where('result', 'passed')->pluck('course_id');
        $credited = $this->creditedCourses($enrollment);
        $done = $passed->concat($credited);
        // Taken here, but nobody recorded how it ended.
        $unknown = $earlier->whereNull('result')->pluck('course_id');

        return $classes->toBase()->map(function (CourseClass $class) use ($passed, $done, $unknown) {
            $title = $class->course->title;
            if ($done->contains($class->course_id)) {
                return $this->problem('passed', $passed->contains($class->course_id) ? "{$title} was passed already." : "{$title} is credited already.", $class);
            }
            [$notKnown, $missing] = $class->course->prerequisites->whereNotIn('id', $done)->toBase()
                ->partition(fn (Course $course) => $unknown->contains($course->id));
            $names = fn (Collection $courses) => Arr::join($courses->pluck('title')->all(), ', ', ' and ');
            $text = [
                ...($missing->isEmpty() ? [] : ["{$title} needs {$names($missing)} first."]),
                ...($notKnown->isEmpty() ? [] : ["{$title} needs {$names($notKnown)}, but no result is recorded yet."]),
            ];

            return $text ? $this->problem('prerequisite', implode(' ', $text), $class) : null;
        })->filter()->values()->all();
    }

    /** One for each two classes that meet at the same time. */
    private function scheduleProblems(Collection $classes): array
    {
        $problems = [];
        foreach ($classes->values() as $i => $one) {
            foreach ($classes->slice($i + 1) as $other) {
                if ($text = $this->overlap($one, $other)) {
                    $problems[] = $this->problem('schedule', $text, $one, $other);
                }
            }
        }

        return $problems;
    }

    /** Null when they don't meet at the same time. */
    private function overlap(CourseClass $one, CourseClass $other): ?string
    {
        $times = $one->schedules->toBase()->crossJoin($other->schedules)->filter(fn (array $pair) => $pair[0]->overlaps($pair[1]))
            ->map(fn (array $pair) => [
                'day' => $pair[0]->dayName(),
                'hours' => ClassSchedule::hours(max($pair[0]->starts_at, $pair[1]->starts_at), min($pair[0]->ends_at, $pair[1]->ends_at)),
            ])->groupBy('hours')
            ->map(fn (Collection $same, string $hours) => 'on '.Arr::join($same->pluck('day')->unique()->all(), ', ', ' and ').", {$hours}");

        return $times->isEmpty() ? null : "{$this->name($one)} and {$this->name($other)} overlap {$times->join(', and ')}.";
    }

    private function unitProblems(TermEnrollment $enrollment, Collection $classes): array
    {
        $units = $this->units($classes);
        $program = $enrollment->program;

        return $units > $program->max_units
            ? [$this->problem('units', "These subjects are {$units} units. The most for {$program->name} is {$program->max_units}.", ...$classes)]
            : [];
    }

    private function problem(string $kind, string $text, CourseClass ...$classes): array
    {
        return ['kind' => $kind, 'text' => $text, 'class_uuids' => array_column($classes, 'uuid')];
    }

    private function units(Collection $classes): float
    {
        return (float) $classes->sum(fn (CourseClass $class) => $class->course->units);
    }

    private function name(CourseClass $class): string
    {
        return "{$class->course->title} {$class->code}";
    }
}

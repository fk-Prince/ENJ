<?php

namespace App\Service;

use App\Enums\EnrollmentStatus;
use App\Enums\StudentLevel;
use App\Enums\StudentType;
use App\Enums\UserRole;
use App\Guard\TermEnrollmentGuard;
use App\Guard\UserGuard;
use App\Http\Requests\SaveEnrollmentStudentRequest;
use App\Models\CreditedSubject;
use App\Models\Program;
use App\Models\School;
use App\Models\Student;
use App\Models\Term;
use App\Models\TermEnrollment;
use App\Models\User;
use App\Repository\TermEnrollmentRepository;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Enrolls one student in one term: a form in steps, then pending, approved, paid and enrolled. The payment is in PaymentService. Step 4 is in EnrollmentSubjectService.
 * Every change reads the enrollment again and locks it, so two people who do something at once wait for each other.
 */
class TermEnrollmentService
{
    /** What an enrollment says about the student, see EnrollmentInfo in api/types.ts. */
    private const INFO = [
        'first_name', 'middle_name', 'last_name', 'suffix', 'birth_date', 'sex', 'address', 'phone', 'email', 'lrn',
        'guardian_name', 'guardian_relationship', 'guardian_phone',
    ];

    private const NO_SUBJECTS = ['academic_status' => null, 'section' => null, 'override_reason' => null];

    public function __construct(
        private TermEnrollmentRepository $termEnrollmentRepository,
        private EnrollmentSubjectService $enrollmentSubjectService,
        private EnrollmentService $enrollmentService,
        private ClassScheduleService $classScheduleService,
        private DocumentService $documentService,
        private GradeService $gradeService,
        private SchoolService $schoolService,
        private TermService $termService,
        private UserService $userService,
        private PaymentService $paymentService,
        private MicrosoftAccountService $microsoftAccountService,
    ) {}

    /** For people it is a day at school, not in UTC. */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::today(config('elms.timezone'));
    }

    /** With every field and always in the same order, or null when nothing was filled in. */
    public static function info(?array $info): ?array
    {
        return $info ? [...array_fill_keys(self::INFO, null), ...Arr::only($info, self::INFO), 'address' => PlaceService::address($info['address'] ?? null)] : null;
    }

    public static function previousSchool(?array $school): ?array
    {
        return $school ? ['name' => $school['name'], 'level' => $school['level'], 'school_year' => $school['school_year'] ?? null] : null;
    }

    /** Students this person manages, also when their account is turned off. */
    public function listRecord(User $office, ?string $search): Collection
    {
        return trim((string) $search) === '' ? collect() : User::managedBy($office)->withRole(UserRole::Student)->search($search, withNumber: true)
            ->with(['student.school', 'lastEnrollment' => ['program', 'term']])
            ->orderBy('last_name')->orderBy('first_name')->orderBy('id')
            ->limit(10)->get();
    }

    /** @param  array{status?: ?string, term?: ?string, school?: ?string, search?: ?string}  $filters */
    public function listEnrollment(User $office, array $filters): LengthAwarePaginator
    {
        return $this->filtered($office, $filters)
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->with(['term', 'school', 'program', ...$this->people('student')])
            ->latest('updated_at')->latest('id')
            ->paginate(50);
    }

    /** @return array<string, int> How many there are with each status, with the same filters. */
    public function countByStatus(User $office, array $filters): array
    {
        $counts = $this->filtered($office, $filters)->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect(EnrollmentStatus::cases())->mapWithKeys(fn (EnrollmentStatus $status) => [$status->value => (int) ($counts[$status->value] ?? 0)])->all();
    }

    /** Of a student, for their own form. The newest term first. */
    public function listOwn(User $student): Collection
    {
        $enrollments = TermEnrollment::ownedBy($student)->with([
            'term', 'school', 'program', 'coveredBy.term', ...$this->people('student'), ...PaymentService::paymentsWith(),
            'classes' => fn ($classes) => $classes->with(['course', 'schedules', ...$this->people('teacher')])->orderBy('classes.id'),
        ])->withSum(['payments as paid_sum' => fn ($payments) => $payments->valid()], 'amount')->orderByDesc(Term::select('starts_on')->whereColumn('terms.id', 'term_enrollments.term_id'))->orderByDesc('id')->get();
        $this->gradeService->addTo($enrollments->toBase()->flatMap->classes, $student);

        return $enrollments;
    }

    /** Loads everything TermEnrollmentResource shows about one. */
    public function withDetails(TermEnrollment $enrollment): TermEnrollment
    {
        return $enrollment->load([
            'term', 'school', 'program', 'credits.course', 'coveredBy.term', ...$this->people('student', 'creator', 'approver', 'enroller'), ...PaymentService::paymentsWith(),
            'classes' => fn ($classes) => $classes->with($this->enrollmentSubjectService->choiceWith())->orderBy('classes.id'),
        ]);
    }

    /**
     * Step 1. It makes the draft, or changes it: then what doesn't fit anymore is cleared.
     *
     * @param  array{student_type: string, school_uuid?: ?string, program_uuid: string, year_level?: ?int, term_uuid: string, student_uuid?: ?string}  $data
     */
    public function saveStart(User $by, ?TermEnrollment $enrollment, array $data): TermEnrollment
    {
        $type = StudentType::from($data['student_type']);
        $school = School::findOrFail($this->schoolService->idFor($by, $data['school_uuid'] ?? null));
        $program = Program::firstWhere('uuid', $data['program_uuid']);
        $yearLevel = $program?->level === StudentLevel::TechVoc ? null : ($data['year_level'] ?? null);
        $problems = $this->startProblems($school, $program, $yearLevel);
        if ($problems) {
            throw ValidationException::withMessages($problems);
        }
        $term = $this->termService->openTerm($data['term_uuid']);

        [$saved, $files] = $this->refuseTaken(fn () => DB::transaction(function () use ($by, $enrollment, $data, $type, $school, $program, $yearLevel, $term) {
            $enrollment = $enrollment ? $this->lock($enrollment) : null;
            if ($enrollment) {
                TermEnrollmentGuard::requireChange($by, $enrollment);
            }
            $student = $type->hasRecord() ? $this->record($by, $enrollment, $data['student_uuid']) : null;
            $this->requireOnlyOne($student, $term, $enrollment);
            $start = [
                'student_type' => $type, 'school_id' => $school->id, 'program_id' => $program->id, 'year_level' => $yearLevel, 'term_id' => $term->id, 'student_id' => $student?->id,
            ];

            return $enrollment
                ? [$enrollment, $this->changeStart($enrollment, $start, $student, $program)]
                : [$this->termEnrollmentRepository->create([...$start, ...$this->fromRecord($student, $program), 'created_by' => $by->id]), []];
        }));
        $this->documentService->delete($files);

        return $this->withDetails($saved);
    }

    /** Step 2. */
    public function saveStudent(User $by, TermEnrollment $enrollment, array $info): TermEnrollment
    {
        return $this->change($by, $enrollment, function (TermEnrollment $enrollment) use ($by, $info) {
            $this->requireNotHere($by, $enrollment, $info);
            $this->termEnrollmentRepository->update($enrollment, ['info' => $info, 'step' => max($enrollment->step, 2)]);
        });
    }

    /**
     * Step 3.
     *
     * @param  array<array{course_id: int, title: string, grade: string, units: float}>  $credits
     */
    public function savePreviousSchool(User $by, TermEnrollment $enrollment, ?array $school, array $credits): TermEnrollment
    {
        return $this->change($by, $enrollment, function (TermEnrollment $enrollment) use ($school, $credits) {
            // The first step could have changed a moment ago.
            $credits = $enrollment->student_type === StudentType::Transferee ? $credits : [];
            $before = $enrollment->credits->map(fn (CreditedSubject $credit) => $credit->only(['course_id', 'title', 'grade', 'units']))->all();
            if ($before !== $credits) {
                $this->termEnrollmentRepository->saveCredits($enrollment, $credits);
                // The reason was about the subjects as they were.
                $enrollment->override_reason = null;
            }
            $this->termEnrollmentRepository->update($enrollment, ['previous_school' => $school, 'step' => max($enrollment->step, 3)]);
        });
    }

    /** Step 5. Files can still come after it was submitted. What the student has to bring is always there, or has a due date. */
    public function saveDocuments(User $by, TermEnrollment $enrollment, array $data): TermEnrollment
    {
        return $this->withDetails($this->documentService->save($enrollment, $data, function (array $documents, TermEnrollment $enrollment) use ($by, $data) {
            TermEnrollmentGuard::requireManage($by, $enrollment);
            $files = $documents['documents'] ?? $enrollment->documents;
            $toFollow = array_key_exists('to_follow', $data) ? $this->toFollow($enrollment, $data['to_follow'] ?? []) : $enrollment->to_follow ?? [];
            // What is here doesn't have to follow anymore.
            $toFollow = array_values(array_filter($toFollow, fn (array $row) => ! $this->hasTitle($files, $row['title'])));
            if ($missing = $this->missingDocuments($enrollment->student_type, $files, $toFollow)) {
                throw ValidationException::withMessages(['documents' => $missing]);
            }

            return $this->termEnrollmentRepository->update($enrollment, [...$documents, 'to_follow' => $toFollow, 'step' => max($enrollment->step, 5)]);
        }));
    }

    /** Checks every step again: something could have changed since it was saved. The errors are listed by step. */
    public function submit(User $by, TermEnrollment $enrollment): TermEnrollment
    {
        return $this->change($by, $enrollment, function (TermEnrollment $enrollment) use ($by) {
            $enrollment->load(['term', 'school', 'program', 'student', 'credits.course.programs']);
            $problems = array_filter([
                'start' => [
                    ...array_values($this->startProblems($enrollment->school, $enrollment->program, $enrollment->year_level)),
                    ...($enrollment->term->is_open ? [] : ["{$enrollment->term->name} is closed. Choose an open term."]),
                    ...($enrollment->student_type->hasRecord() && ! $enrollment->student ? ['Choose a student.'] : []),
                ],
                'student' => $this->infoProblems($by, $enrollment),
                'previous_school' => [
                    ...($enrollment->previous_school || $enrollment->student_type->hasRecord() ? [] : ['Fill in the previous school.']),
                    ...$enrollment->credits->reject(fn (CreditedSubject $credit) => $credit->course->programs->contains($enrollment->program_id))
                        ->map(fn (CreditedSubject $credit) => "{$credit->course->title} isn't a subject of {$enrollment->program->name} anymore. Change the credited subjects.")->values(),
                ],
                'subjects' => $this->subjectProblems($enrollment),
                'documents' => $this->missingDocuments($enrollment->student_type, $enrollment->documents, $enrollment->to_follow),
            ]);
            if ($problems) {
                throw ValidationException::withMessages($problems);
            }
            $this->termEnrollmentRepository->update($enrollment, ['status' => EnrollmentStatus::Pending, 'submitted_at' => now()]);
        });
    }

    public function approve(User $by, TermEnrollment $enrollment): TermEnrollment
    {
        $enrollment = DB::transaction(function () use ($by, $enrollment) {
            $enrollment = $this->lock($enrollment);
            TermEnrollmentGuard::requireStatus($by, $enrollment, EnrollmentStatus::Pending);
            $this->enrollmentSubjectService->requireFine($enrollment);
            // The amounts stay as they are now, also when the program changes later.
            $this->termEnrollmentRepository->update($enrollment, [
                'status' => EnrollmentStatus::Approved, 'approved_by' => $by->id, 'approved_at' => now(), 'return_note' => null, ...$this->paymentService->amounts($enrollment),
            ]);

            return $this->paymentService->settle($enrollment);
        });
        if ($enrollment->status === EnrollmentStatus::Approved) {
            $this->paymentService->tellCashiers($enrollment);
        }

        return $this->withDetails($enrollment);
    }

    /** For correction. */
    public function giveBack(User $by, TermEnrollment $enrollment, string $note): TermEnrollment
    {
        return $this->withDetails(DB::transaction(function () use ($by, $enrollment, $note) {
            $enrollment = $this->lock($enrollment);
            TermEnrollmentGuard::requireStatus($by, $enrollment, EnrollmentStatus::Pending, EnrollmentStatus::Approved, EnrollmentStatus::Paid);

            return $this->termEnrollmentRepository->update($enrollment, ['status' => EnrollmentStatus::Returned, 'return_note' => $note, 'approved_by' => null, 'approved_at' => null, 'covered_by_id' => null, 'paid_at' => null]);
        }));
    }

    /**
     * Now the student gets their account, or their record is updated, and they are put in the classes. All of it or nothing.
     *
     * @param  string|null  $email  The school email of someone new, for a Microsoft account that exists. Without it they get both.
     * @return array{TermEnrollment, array{email: string, password: string}|null} And their new Microsoft account.
     */
    public function enroll(User $by, TermEnrollment $enrollment, ?string $email): array
    {
        $enrollment = $this->refuseTaken(fn () => DB::transaction(function () use ($by, $enrollment, $email) {
            $enrollment = $this->lock($enrollment);
            TermEnrollmentGuard::requireStatus($by, $enrollment, EnrollmentStatus::Paid);
            $enrollment->load(['term', 'program', 'student.student.school']);
            $this->termService->openTerm($enrollment->term->uuid);
            $this->enrollmentSubjectService->requireFine($enrollment);
            $this->requireNotHere($by, $enrollment, $enrollment->info);

            $student = $enrollment->student ? $this->updateRecord($by, $enrollment) : $this->addStudent($enrollment, $email);
            $classes = $enrollment->classes()->with('course')->get();
            $this->classScheduleService->chooseMissing($classes, $enrollment);
            $this->enrollmentService->place($classes, [$student->uuid]);

            return $this->termEnrollmentRepository->update($enrollment, ['student_id' => $student->id, 'status' => EnrollmentStatus::Enrolled, 'enrolled_by' => $by->id, 'enrolled_at' => now()]);
        }));
        // They are enrolled, also when Microsoft doesn't answer. Then it can be done again.
        $account = $this->microsoftAccountService->isOn() && $this->awaitsMicrosoft($enrollment) ? rescue(fn () => $this->microsoftAccountService->make($enrollment->student()->firstOrFail())) : null;

        return [$this->withDetails($enrollment), $account];
    }

    /**
     * Again, because it didn't work when they were enrolled.
     *
     * @return array{TermEnrollment, array{email: string, password: string}}
     */
    public function makeMicrosoftAccount(User $by, TermEnrollment $enrollment): array
    {
        TermEnrollmentGuard::requireStatus($by, $enrollment, EnrollmentStatus::Enrolled);
        abort_unless($this->awaitsMicrosoft($enrollment), 409, 'The Microsoft account of this student is made already.');
        abort_unless($this->microsoftAccountService->isOn(), 503, "The Microsoft settings of the eLMS aren't filled in. Ask an administrator to do that first.");

        try {
            $account = $this->microsoftAccountService->make($enrollment->student()->firstOrFail());
        } catch (Throwable $problem) {
            report($problem);
            abort(503, $problem instanceof ConnectionException
                ? "Microsoft can't be reached right now. Try again in a few minutes."
                : "Microsoft didn't make the account. Try again later. If it stays like this, ask an administrator to check the Microsoft settings.");
        }

        return [$this->withDetails($enrollment), $account];
    }

    private function awaitsMicrosoft(TermEnrollment $enrollment): bool
    {
        return Student::whereKey($enrollment->student_id)->whereNotNull('microsoft_password')->exists();
    }

    /** With its files. An enrolled student stays in the list. */
    public function deleteEnrollment(User $by, TermEnrollment $enrollment): void
    {
        $files = DB::transaction(function () use ($by, $enrollment) {
            $enrollment = $this->lock($enrollment);
            TermEnrollmentGuard::requireManage($by, $enrollment);
            abort_if($enrollment->status === EnrollmentStatus::Enrolled, 409, "This student is enrolled, so this can't be deleted anymore.");
            abort_if($enrollment->payments()->exists(), 409, "There are payments for this enrollment, so it can't be deleted. Return it for correction instead.");
            $this->termEnrollmentRepository->delete($enrollment);

            return $enrollment->documents;
        });
        $this->documentService->delete($files);
    }

    private function filtered(User $office, array $filters): Builder
    {
        return TermEnrollment::managedBy($office)->search($filters['search'] ?? null)
            ->when($filters['term'] ?? null, fn ($query, $uuid) => $query->whereHas('term', fn ($term) => $term->where('uuid', $uuid)))
            ->when($filters['school'] ?? null, fn ($query, $uuid) => $query->whereHas('school', fn ($school) => $school->where('uuid', $uuid)));
    }

    /** Only their name, and of the student their number. Not what a user always loads. */
    private function people(string ...$relations): array
    {
        return array_map(fn (string $relation) => fn ($person) => $person->withoutEagerLoads()->with($relation === 'student' ? ['student'] : []), array_combine($relations, $relations));
    }

    private function lock(TermEnrollment $enrollment): TermEnrollment
    {
        return TermEnrollment::whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
    }

    /** @param  Closure(TermEnrollment): void  $save  Gets it as it is now, while it can change. */
    private function change(User $by, TermEnrollment $enrollment, Closure $save): TermEnrollment
    {
        return $this->withDetails(DB::transaction(function () use ($by, $enrollment, $save) {
            $enrollment = $this->lock($enrollment);
            TermEnrollmentGuard::requireChange($by, $enrollment);
            $save($enrollment);

            return $enrollment;
        }));
    }

    /**
     * When two people save the same thing at once, both can pass the checks. Then the database refuses the second one.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $save
     * @return TResult
     */
    private function refuseTaken(Closure $save): mixed
    {
        try {
            return $save();
        } catch (UniqueConstraintViolationException $problem) {
            throw match (true) {
                in_array('email', $problem->columns, true) => $this->emailTaken(),
                in_array('lrn', $problem->columns, true) => ValidationException::withMessages(['lrn' => 'Another student has this LRN already. Check the number.']),
                in_array('term_id', $problem->columns, true) => ValidationException::withMessages(['student_uuid' => 'This student has an enrollment in this term already.']),
                default => $problem,
            };
        }
    }

    private function emailTaken(): ValidationException
    {
        return ValidationException::withMessages(['email' => __('validation.unique', ['attribute' => __('validation.attributes.email')])]);
    }

    /** @return array<string, string> What isn't right in step 1, by field. */
    private function startProblems(School $school, ?Program $program, ?int $yearLevel): array
    {
        $years = match ($program?->level) {
            StudentLevel::SeniorHigh => [11, 12],
            StudentLevel::College => range(1, $program->years),
            default => [],
        };

        return array_filter([
            'program_uuid' => match (true) {
                ! $program => 'Choose a program.',
                ! $program->is_active => "{$program->name} is inactive. Choose another program.",
                // Of a school without levels nobody filled in yet what it offers.
                $program->level !== StudentLevel::TechVoc && $school->levels && ! in_array($program->level->value, $school->levels, true) => "{$school->name} doesn't offer this level. Choose another program.",
                default => null,
            },
            'year_level' => $years && ! in_array($yearLevel, $years, true) ? 'Choose a year or grade.' : null,
        ]);
    }

    /** The student of this enrollment can stay, also when someone else manages them now. */
    private function record(User $by, ?TermEnrollment $enrollment, string $uuid): User
    {
        $student = User::where('uuid', $uuid)->withRole(UserRole::Student)->first();
        if (! $student || ($student->id !== $enrollment?->student_id && ! UserGuard::canManage($by, $student))) {
            throw ValidationException::withMessages(['student_uuid' => 'Choose a student from the list.']);
        }

        return $student;
    }

    private function requireOnlyOne(?User $student, Term $term, ?TermEnrollment $enrollment): void
    {
        $other = $student?->termEnrollments()->where('term_id', $term->id)->whereKeyNot($enrollment?->id)->with('school')->first();
        if ($other) {
            throw ValidationException::withMessages(['student_uuid' => "{$student->name} has an enrollment in {$term->name} already, at {$other->school->name}. Its status is \"{$other->status->label()}\"."]);
        }
    }

    /** @return array<array> The files that nobody needs anymore. */
    private function changeStart(TermEnrollment $enrollment, array $start, ?User $student, Program $program): array
    {
        $before = $enrollment->student_type;
        $hadRecord = $enrollment->student_id !== null;
        $files = [];
        $enrollment->fill($start);
        $isOther = $enrollment->isDirty('student_id');
        $needsSubjects = $isOther || $enrollment->isDirty(['term_id', 'school_id', 'program_id', 'year_level']);

        if ($isOther) {
            $enrollment->fill([...$this->fromRecord($student, $program), 'step' => 1]);
            if ($hadRecord) {
                // These were papers of someone else.
                $files = $enrollment->documents ?? [];
                $enrollment->fill(['documents' => null, 'to_follow' => null]);
            }
        } elseif ($program->level !== StudentLevel::SeniorHigh && ($enrollment->info['lrn'] ?? null)) {
            $enrollment->info = [...$enrollment->info, 'lrn' => null];
        }

        $credits = $enrollment->credits()->with('course.programs')->get();
        $kept = $isOther || $start['student_type'] !== StudentType::Transferee
            ? $credits->take(0)
            : $credits->filter(fn (CreditedSubject $credit) => $credit->course->programs->contains($program));
        if ($kept->count() < $credits->count()) {
            $this->termEnrollmentRepository->saveCredits($enrollment, $kept->map(fn (CreditedSubject $credit) => $credit->only(['course_id', 'title', 'grade', 'units']))->values()->all());
            $enrollment->override_reason = null;
        }

        if ($needsSubjects) {
            $this->termEnrollmentRepository->clearClasses($enrollment);
            $enrollment->fill([...self::NO_SUBJECTS, 'step' => min($enrollment->step, 3)]);
        }

        if ($before !== $start['student_type']) {
            $gone = array_diff($before->documents(), $start['student_type']->documents());
            $enrollment->to_follow = array_values(array_filter($enrollment->to_follow ?? [], fn (array $row) => ! in_array($row['title'], $gone, true)));
            if ($this->missingDocuments($start['student_type'], $enrollment->documents, $enrollment->to_follow)) {
                $enrollment->step = min($enrollment->step, 4);
            }
        }
        $this->termEnrollmentRepository->update($enrollment, []);

        return $files;
    }

    /** What is known already about someone with a record. */
    private function fromRecord(?User $student, Program $program): array
    {
        if (! $student) {
            return ['info' => null, 'previous_school' => null];
        }
        $record = $student->student;

        return [
            'info' => self::info([
                ...$student->only(['first_name', 'middle_name', 'last_name', 'suffix']),
                ...$record->only(['sex', 'address', 'phone', 'guardian_name', 'guardian_relationship', 'guardian_phone']),
                'birth_date' => $record->birth_date?->toDateString(),
                'email' => $record->personal_email,
                'lrn' => $program->level === StudentLevel::SeniorHigh ? $record->lrn : null,
            ]),
            'previous_school' => $student->lastEnrollment()->first()?->previous_school,
        ];
    }

    /** @return array<string> What isn't right in step 2. */
    private function infoProblems(User $by, TermEnrollment $enrollment): array
    {
        if (! $enrollment->info) {
            return ['Fill in the student info.'];
        }
        $wrong = Validator::make($enrollment->info, SaveEnrollmentStudentRequest::rulesFor($enrollment->info, $enrollment->program->level))->errors()->all();

        return $wrong ?: array_values($this->whereTheyAre($by, $enrollment, $enrollment->info));
    }

    /** @return array<string> */
    private function subjectProblems(TermEnrollment $enrollment): array
    {
        try {
            $this->enrollmentSubjectService->requireFine($enrollment);
            $this->enrollmentSubjectService->requirePlaces($enrollment);
        } catch (ValidationException $problem) {
            return Arr::flatten($problem->errors());
        }

        return [];
    }

    private function requireNotHere(User $by, TermEnrollment $enrollment, array $info): void
    {
        $problems = $this->whereTheyAre($by, $enrollment, $info);
        if ($problems) {
            throw ValidationException::withMessages($problems);
        }
    }

    /**
     * Someone new could be a student here already, or have another enrollment in this term. Of another school only its name is told.
     *
     * @return array<string, string> By field.
     */
    private function whereTheyAre(User $by, TermEnrollment $enrollment, array $info): array
    {
        $this->termEnrollmentRepository->waitForOthers();
        $students = fn () => User::query()->with('student.school')->whereKeyNot($enrollment->student_id);
        $others = fn () => TermEnrollment::with('school')->whereKeyNot($enrollment->id)->where('term_id', $enrollment->term_id)->whereNot('status', EnrollmentStatus::Enrolled);
        $sameName = fn (Builder $query, string $first, string $last) => $query
            ->whereRaw("lower({$first}) = lower(?)", [$info['first_name']])->whereRaw("lower({$last}) = lower(?)", [$info['last_name']]);

        if ($info['lrn']) {
            $problem = $this->placeOf($by, $enrollment, 'this LRN',
                $students()->whereHas('student', fn ($student) => $student->where('lrn', $info['lrn']))->first(),
                $others()->where('info->lrn', $info['lrn'])->first());
            if ($problem) {
                return ['lrn' => $problem];
            }
        }
        // With a record, it is known who they are.
        $problem = $enrollment->student_id ? null : $this->placeOf($by, $enrollment, 'this name and date of birth',
            $sameName($students()->whereHas('student', fn ($student) => $student->where('birth_date', $info['birth_date'])), 'first_name', 'last_name')->first(),
            $sameName($others()->where('info->birth_date', $info['birth_date']), "info->>'first_name'", "info->>'last_name'")->first());

        return $problem ? ['last_name' => $problem] : [];
    }

    private function placeOf(User $by, TermEnrollment $enrollment, string $what, ?User $student, ?TermEnrollment $other): ?string
    {
        return match (true) {
            $student && $enrollment->student_id => "Another student has {$what} already. Check the number.",
            $student && UserGuard::canManage($by, $student) => "A student with {$what} is here already, with number {$student->student->student_number}. Choose \"Old student\" or \"Returnee\" in step 1.",
            (bool) $student => "A student with {$what} is at {$student->student->school->name} already. Ask that school, or an administrator.",
            (bool) $other => "Someone with {$what} has an enrollment in this term already, at {$other->school->name}.",
            default => null,
        };
    }

    /**
     * @param  array<array{title: string, due_on: string}>  $rows
     * @return array<array{title: string, due_on: string}>
     */
    private function toFollow(TermEnrollment $enrollment, array $rows): array
    {
        $rows = array_map(fn (array $row) => ['title' => $row['title'], 'due_on' => $row['due_on']], $rows);
        $old = collect($enrollment->to_follow)->pluck('due_on', 'title');
        $today = self::today()->toDateString();
        // One that is late already can stay as it is.
        $late = array_filter($rows, fn (array $row) => $row['due_on'] < $today && ($old[$row['title']] ?? null) !== $row['due_on']);
        if ($late) {
            throw ValidationException::withMessages(array_fill_keys(array_map(fn (int $index) => "to_follow.{$index}.due_on", array_keys($late)), 'Choose today or a later day.'));
        }

        return $rows;
    }

    /** @return array<string> One message for each document that isn't there and has no due date. */
    private function missingDocuments(StudentType $type, ?array $documents, ?array $toFollow): array
    {
        $rows = [...$documents ?? [], ...$toFollow ?? []];

        return array_values(array_map(fn (string $title) => "{$title}: add the file, or a due date when it follows later.",
            array_filter($type->documents(), fn (string $title) => ! $this->hasTitle($rows, $title))));
    }

    private function hasTitle(?array $rows, string $title): bool
    {
        return in_array(mb_strtolower($title), array_map(mb_strtolower(...), array_column($rows ?? [], 'title')), true);
    }

    /** Without an email they get one, and a Microsoft account that is made after this. */
    private function addStudent(TermEnrollment $enrollment, ?string $email): User
    {
        $account = $this->account($enrollment);
        $isNew = $email === null;
        $email = $isNew ? $this->microsoftAccountService->freeEmail($account['first_name'], $account['last_name'])[0] : mb_strtolower(trim($email));
        if (User::where('email', $email)->exists()) {
            throw $this->emailTaken();
        }

        $student = $this->userService->createUser(['role' => UserRole::Student->value, 'email' => $email, ...$account]);
        if ($isNew) {
            $this->microsoftAccountService->prepare($student);
        }

        return $student;
    }

    private function updateRecord(User $by, TermEnrollment $enrollment): User
    {
        $student = $enrollment->student;
        // They could have moved to another school since this was started.
        abort_unless(UserGuard::canManage($by, $student), 403, "This student is at {$student->student->school->name} now. Someone who also looks after that school has to enroll them.");

        // Whoever is enrolled can log in, also when their account was turned off.
        return $this->userService->updateUser($student, [...$this->account($enrollment), 'is_active' => true], $by);
    }

    /** What goes to the record of the student. */
    private function account(TermEnrollment $enrollment): array
    {
        $info = self::info($enrollment->info);

        return [
            ...Arr::except($info, ['email', 'lrn']), 'personal_email' => $info['email'],
            // Only asked for senior high. The one they have from then stays.
            ...($enrollment->program->level === StudentLevel::SeniorHigh ? ['lrn' => $info['lrn']] : []),
            'school_id' => $enrollment->school_id, 'level' => $enrollment->program->level->value, 'year_level' => $enrollment->year_level,
        ];
    }
}

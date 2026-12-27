<?php

namespace Tests\Feature;

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\CourseClass;
use App\Models\Program;
use App\Models\School;
use App\Models\Term;
use App\Models\TermEnrollment;
use App\Models\User;
use App\Service\TermEnrollmentService;
use App\Service\UserService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** One student in one term: the steps of the form, submitting, approving and enrolling. The subjects are in EnrollmentSubjectTest. */
class TermEnrollmentTest extends TestCase
{
    private const API = '/api/term-enrollments';

    private const NEW_PAPERS = ['Birth certificate', 'Report card', 'Good moral certificate', 'ID photo'];

    private User $registrar;

    private Program $program;

    private CourseClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-01 04:00:00');
        $this->registrar = User::factory()->admin('school_registrar')->create();
        $this->program = $this->program();
        // Nothing to pay, so approving is enough. The cashier is in PaymentTest.
        $this->program->update(['enrollment_fee' => 0]);
        $course = $this->course(User::factory()->teacher()->create());
        $course->programs()->attach($this->program);
        $this->class = $this->firstClass($course);
        $this->actingAs($this->registrar);
    }

    private function start(array $more = []): array
    {
        return ['student_type' => 'new', 'program_uuid' => $this->program->uuid, 'year_level' => 1, 'term_uuid' => $this->term()->uuid, ...$more];
    }

    private function info(array $more = []): array
    {
        return [
            'first_name' => 'Ana', 'last_name' => 'Lopez', 'birth_date' => '2000-05-06', 'sex' => 'female', 'phone' => '0977 117 1913', 'email' => 'Ana.Home@example.com',
            'address' => ['province' => 'Davao del Sur', 'city' => 'Davao City', 'barangay' => 'Buhangin'], ...$more,
        ];
    }

    private function draft(array $more = []): TermEnrollment
    {
        return TermEnrollment::firstWhere('uuid', $this->postJson(self::API, $this->start($more))->assertCreated()->json('data.uuid'));
    }

    private function step(TermEnrollment $enrollment, string $step, array $data): TestResponse
    {
        return $this->putJson(self::API."/{$enrollment->uuid}/{$step}", $data);
    }

    private function act(TermEnrollment $enrollment, string $action, array $data = []): TestResponse
    {
        return $this->postJson(self::API."/{$enrollment->uuid}/{$action}", $data);
    }

    private function pdf(string $name = 'paper.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%test");
    }

    private function documents(TermEnrollment $enrollment, array $data): TestResponse
    {
        return $this->post(self::API."/{$enrollment->uuid}/documents", ['_method' => 'PUT', ...$data], ['Accept' => 'application/json']);
    }

    private function follows(array $titles, string $day = '2026-08-01'): array
    {
        return array_map(fn (string $title) => ['title' => $title, 'due_on' => $day], $titles);
    }

    /** Every step saved. */
    private function filled(array $start = [], array $info = []): TermEnrollment
    {
        $enrollment = $this->draft($start);
        $this->step($enrollment, 'student', $this->info($info))->assertOk();
        $this->step($enrollment, 'previous-school', ['name' => 'Davao High', 'level' => 'Grade 12', 'school_year' => '2025-2026'])->assertOk();
        $this->step($enrollment, 'subjects', ['academic_status' => 'irregular', 'class_uuids' => [$this->class->uuid]])->assertOk();
        $this->documents($enrollment, ['to_follow' => $this->follows($enrollment->student_type->documents())])->assertOk();

        return $enrollment;
    }

    private function approved(array $start = [], array $info = []): TermEnrollment
    {
        $enrollment = $this->filled($start, $info);
        $this->act($enrollment, 'submit')->assertOk();
        $this->act($enrollment, 'approve')->assertOk();

        return $enrollment;
    }

    /** Someone with a record, with everything that is known about them. */
    private function known(array $more = []): User
    {
        $student = User::factory()->student('college', 1)->create(['first_name' => 'Ben', 'last_name' => 'Bato']);
        $student->student->update(['birth_date' => '2001-02-03', 'sex' => 'male', 'address' => $this->info()['address'], 'phone' => '+639771171913', 'personal_email' => 'ben@home.example', ...$more]);

        return $student;
    }

    public function test_a_new_student_from_the_first_step_to_the_classes(): void
    {
        $enrollment = $this->draft();
        $this->getJson(self::API."/{$enrollment->uuid}")->assertOk()->assertJson(['data' => [
            'status' => 'draft', 'can_change' => true, 'step' => 1, 'student_type' => 'new', 'year_level' => 1, 'name' => '', 'student' => null, 'info' => null, 'previous_school' => null,
            'term' => ['name' => '2026-2027', 'is_open' => true], 'school' => ['code' => 'ENJ'], 'program' => ['code' => 'BSIT', 'level' => 'college', 'years' => 4, 'max_units' => 24],
            'required_documents' => self::NEW_PAPERS, 'created_by' => $this->registrar->name, 'credits' => [], 'classes' => [], 'problems' => [], 'documents' => [], 'to_follow' => [],
        ]]);

        $this->step($enrollment, 'student', $this->info())->assertOk()->assertJsonPath('data.step', 2)->assertJsonPath('data.name', 'Ana Lopez')
            ->assertJsonPath('data.info.phone', '+639771171913')->assertJsonPath('data.info.email', 'ana.home@example.com')->assertJsonPath('data.info.address.zip_code', null);
        $this->step($enrollment, 'previous-school', ['name' => 'Davao High', 'level' => 'Grade 12'])->assertOk()->assertJsonPath('data.step', 3)
            ->assertJsonPath('data.previous_school', ['name' => 'Davao High', 'level' => 'Grade 12', 'school_year' => null]);
        $this->step($enrollment, 'subjects', ['academic_status' => 'irregular', 'class_uuids' => [$this->class->uuid]])->assertOk()->assertJsonPath('data.step', 4);
        $this->documents($enrollment, ['documents' => [['title' => 'Birth certificate', 'file' => $this->pdf()]], 'to_follow' => $this->follows(array_slice(self::NEW_PAPERS, 1))])
            ->assertOk()->assertJsonPath('data.step', 5)->assertJsonPath('data.to_follow_count', 3)->assertJsonPath('data.to_follow_due', '2026-08-01');

        $this->act($enrollment, 'submit')->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.can_change', false);
        $this->assertSame(0, User::whereHas('student')->count());
        $this->act($enrollment, 'approve')->assertOk()->assertJsonPath('data.status', 'paid')->assertJsonPath('data.approved_by', $this->registrar->name);
        $this->act($enrollment, 'enroll')->assertJsonPath('errors', ['email' => ['Enter the school email address.']]);
        $student = $this->act($enrollment, 'enroll', ['email' => ' Ana@ENJ.example '])->assertOk()->assertJsonPath('data.status', 'enrolled')->assertJsonPath('data.student.email', 'ana@enj.example')->json('data.student');

        $user = User::firstWhere('uuid', $student['uuid']);
        $this->assertSame(['Ana', 'Lopez', true, null], [$user->first_name, $user->last_name, $user->is_active, $user->password]);
        $this->assertSame([$student['student_number'], 1, 'college', '2000-05-06', 'female', '+639771171913', 'ana.home@example.com', 'Buhangin', $this->registrar->schoolIds()[0]], [
            $user->student->student_number, $user->student->year_level, $user->student->level->value, $user->student->birth_date->toDateString(), $user->student->sex, $user->student->phone,
            $user->student->personal_email, $user->student->address['barangay'], $user->student->school_id,
        ]);
        $this->assertSame([$this->class->id], $user->classes()->pluck('classes.id')->all());
        $this->assertSame(1, $user->notifications()->count());

        // A second click finds that it is done already.
        $this->act($enrollment, 'enroll', ['email' => 'ana2@enj.example'])->assertConflict();
        $this->assertSame(1, User::whereHas('student')->count());
        $this->deleteJson(self::API."/{$enrollment->uuid}")->assertConflict();
        $this->step($enrollment, 'student', $this->info())->assertConflict();
    }

    public function test_only_the_office_of_the_school_gets_to_it(): void
    {
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        $enrollment = $this->draft();
        $this->documents($enrollment, ['documents' => [['title' => 'Birth certificate', 'file' => $this->pdf()]], 'to_follow' => $this->follows(array_slice(self::NEW_PAPERS, 1))])->assertOk();
        $url = self::API."/{$enrollment->uuid}";
        $paper = "{$url}/documents/{$enrollment->fresh()->documents[0]['id']}";
        $tries = [
            ['GET', $url, []], ['DELETE', $url, []], ['PUT', "{$url}/start", $this->start()], ['PUT', "{$url}/student", $this->info()], ['PUT', "{$url}/previous-school", []], ['GET', "{$url}/subjects", []],
            ['PUT', "{$url}/documents", []], ['GET', $paper, []], ['POST', "{$url}/submit", []], ['POST', "{$url}/approve", []], ['POST', "{$url}/return", ['note' => 'x']], ['POST', "{$url}/enroll", ['email' => 'a@b.example']], ['POST', "{$url}/microsoft-account", []],
        ];

        foreach (['school_registrar', 'school_admin'] as $role) {
            $this->actingAs(User::factory()->admin($role)->inSchool($far)->create());
            foreach ($tries as [$method, $path, $data]) {
                $this->json($method, $path, $data)->assertForbidden();
            }
            $this->getJson(self::API)->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.counts.draft', 0);
        }
        foreach ([User::factory()->teacher()->create(), User::factory()->student()->create(), User::factory()->create()] as $user) {
            $this->actingAs($user);
            foreach ([...$tries, ['GET', self::API, []], ['POST', self::API, $this->start()], ['GET', '/api/enrollment/records?search=a', []]] as [$method, $path, $data]) {
                $this->json($method, $path, $data)->assertForbidden();
            }
        }
        foreach (['school_admin', 'super_admin'] as $role) {
            $this->actingAs(User::factory()->admin($role)->create());
            $this->getJson($url)->assertOk();
            $this->get($paper)->assertOk()->assertDownload('paper.pdf');
            $this->getJson(self::API)->assertJsonCount(1, 'data');
        }
        $this->getJson("{$url}/documents/unknown")->assertNotFound();
        $this->assertDatabaseCount('term_enrollments', 1);
    }

    public function test_the_first_step_refuses_what_does_not_fit(): void
    {
        $this->postJson(self::API, [])->assertJsonPath('errors', [
            'student_type' => ['Choose the kind of student.'], 'program_uuid' => ['Choose a program.'], 'term_uuid' => ['Choose a term.'], 'student_uuid' => ['Choose a student.'],
        ]);
        $refused = fn (array $data, string $field) => $this->postJson(self::API, $this->start($data))->assertUnprocessable()->assertOnlyJsonValidationErrors($field);
        $refused(['year_level' => 5], 'year_level');
        $refused(['year_level' => null], 'year_level');
        $refused(['term_uuid' => $this->term('2025-2026', '2025-06-01', false)->uuid], 'term_uuid');
        $refused(['program_uuid' => $this->program('OLD', false)->uuid], 'program_uuid');
        $refused(['student_uuid' => $this->known()->uuid], 'student_uuid');
        $refused(['student_type' => 'old'], 'student_uuid');
        $refused(['student_type' => 'old', 'student_uuid' => $this->registrar->uuid], 'student_uuid');
        $stranger = User::factory()->student()->inSchool(School::create(['name' => 'Far School', 'code' => 'FAR']))->create();
        $refused(['student_type' => 'returnee', 'student_uuid' => $stranger->uuid], 'student_uuid');

        // This school only has senior high now. Tech-voc is always fine, and has no years.
        $this->registrar->personel->schools[0]->update(['levels' => ['senior_high']]);
        $refused([], 'program_uuid');
        $senior = Program::create(['name' => 'STEM', 'code' => 'STEM', 'level' => 'senior_high', 'years' => 2]);
        $refused(['program_uuid' => $senior->uuid, 'year_level' => 10], 'year_level');
        $welding = Program::create(['name' => 'Welding NC II', 'code' => 'SMAW', 'level' => 'tech_voc', 'years' => 1]);
        $this->postJson(self::API, $this->start(['program_uuid' => $welding->uuid, 'year_level' => 3]))->assertCreated()->assertJsonPath('data.year_level', null);

        // Who works at one school gets that one. A super admin chooses.
        $this->postJson(self::API, $this->start(['program_uuid' => $senior->uuid, 'year_level' => 11, 'school_uuid' => $stranger->student->school()->value('uuid')]))->assertCreated()->assertJsonPath('data.school.code', 'ENJ');
        $this->actingAs(User::factory()->admin()->create());
        $refused([], 'school_uuid');
    }

    public function test_an_old_student_is_found_and_their_record_is_filled_in(): void
    {
        $ben = $this->known(['guardian_name' => 'May Bato']);
        $ben->update(['is_active' => false]);
        User::factory()->student()->inSchool(School::create(['name' => 'Far School', 'code' => 'FAR']))->create(['first_name' => 'Ben']);
        $this->getJson('/api/enrollment/records?search=')->assertOk()->assertJsonCount(0, 'data');
        $row = ['uuid' => $ben->uuid, 'name' => 'Ben Bato', 'student_number' => $ben->student->student_number, 'level' => 'college', 'year_level' => 1, 'school' => ['uuid' => $ben->student->school()->value('uuid'), 'name' => 'ENJ Test School', 'code' => 'ENJ'], 'is_active' => false, 'program' => null, 'last_term' => null];
        $this->getJson('/api/enrollment/records?search=ben')->assertExactJson(['data' => [$row]]);
        $this->getJson("/api/enrollment/records?search={$ben->student->student_number}")->assertJsonCount(1, 'data');

        $enrollment = $this->draft(['student_type' => 'returnee', 'student_uuid' => $ben->uuid, 'year_level' => 2]);
        $this->getJson(self::API."/{$enrollment->uuid}")->assertJsonPath('data.student.student_number', $ben->student->student_number)->assertJsonPath('data.step', 1)
            ->assertJsonPath('data.info.birth_date', '2001-02-03')->assertJsonPath('data.info.email', 'ben@home.example')->assertJsonPath('data.info.guardian_name', 'May Bato')->assertJsonPath('data.required_documents', []);

        // One for each student in a term.
        $this->postJson(self::API, $this->start(['student_type' => 'old', 'student_uuid' => $ben->uuid]))->assertOnlyJsonValidationErrors('student_uuid');
        $this->postJson(self::API, $this->start(['student_type' => 'old', 'student_uuid' => $ben->uuid, 'term_uuid' => $this->term('Semester 2', '2026-11-01')->uuid]))->assertCreated();

        $this->step($enrollment, 'student', $this->info(['first_name' => 'Benjamin', 'last_name' => 'Bato', 'middle_name' => 'C']))->assertOk();
        $this->step($enrollment, 'previous-school', [])->assertOk()->assertJsonPath('data.previous_school', null);
        $this->step($enrollment, 'previous-school', ['name' => 'Davao High'])->assertJsonPath('errors', ['level' => ['Enter the last level they completed.']]);
        $this->step($enrollment, 'subjects', ['academic_status' => 'irregular', 'class_uuids' => [$this->class->uuid]])->assertOk();
        $this->act($enrollment, 'submit')->assertOk();
        $this->act($enrollment, 'approve')->assertOk();
        $number = $ben->student->student_number;
        $this->act($enrollment, 'enroll', ['email' => 'other@enj.example'])->assertOk()->assertJsonPath('data.student.uuid', $ben->uuid)->assertJsonPath('data.student.email', $ben->email);
        $ben = User::find($ben->id);
        $this->assertSame(['Benjamin', 'C', true, 2, $number, null], [$ben->first_name, $ben->middle_name, $ben->is_active, $ben->student->year_level, $ben->student->student_number, $ben->student->guardian_name]);
        $this->assertSame([$this->class->id], $ben->classes()->pluck('classes.id')->all());
        $this->getJson('/api/enrollment/records?search=ben')->assertJsonPath('data.0.program.uuid', $this->program->uuid)->assertJsonPath('data.0.last_term', '2026-2027');
    }

    public function test_the_student_info_is_checked(): void
    {
        $enrollment = $this->draft();
        $errors = $this->step($enrollment, 'student', [])->assertUnprocessable()->json('errors');
        $this->assertSame(['first_name', 'last_name', 'birth_date', 'sex', 'address.province', 'address.city', 'address.barangay', 'phone'], array_keys($errors));
        $this->assertSame(['Choose a province.', 'Choose the sex.'], [$errors['address.province'][0], $errors['sex'][0]]);
        $refused = fn (array $data, string ...$fields) => $this->step($enrollment, 'student', $this->info($data))->assertUnprocessable()->assertOnlyJsonValidationErrors($fields);
        $refused(['birth_date' => '2026-07-01'], 'birth_date', 'guardian_name', 'guardian_relationship', 'guardian_phone');
        $refused(['phone' => '123', 'email' => 'ana', 'sex' => 'x'], 'phone', 'email', 'sex');
        $refused(['address' => ['province' => 'Davao del Sur', 'city' => 'Cebu City', 'barangay' => 'Lahug']], 'address.city', 'address.barangay');
        $refused(['address' => 'Davao'], 'address', 'address.province', 'address.city', 'address.barangay');
        // Only senior high has one.
        $refused(['lrn' => '123456789012'], 'lrn');

        // 18 today is old enough. A day younger needs a guardian, and half a guardian is never fine.
        $guardian = ['guardian_name' => 'May Lopez', 'guardian_relationship' => 'Mother', 'guardian_phone' => '0977 117 1914'];
        $this->step($enrollment, 'student', $this->info(['birth_date' => '2008-07-01']))->assertOk();
        $refused(['birth_date' => '2008-07-02'], ...array_keys($guardian));
        $refused(['guardian_name' => 'May Lopez'], 'guardian_relationship', 'guardian_phone');
        $this->step($enrollment, 'student', $this->info(['birth_date' => '2008-07-02', ...$guardian]))->assertOk()->assertJsonPath('data.info.guardian_phone', '+639771171914');
    }

    public function test_someone_who_is_here_already_is_not_new(): void
    {
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        $senior = Program::create(['name' => 'STEM', 'code' => 'STEM', 'level' => 'senior_high', 'years' => 2]);
        $ben = $this->known(['lrn' => '111111111111']);
        $stranger = User::factory()->student()->inSchool($far)->create(['first_name' => 'Cy', 'last_name' => 'Cruz']);
        $stranger->student->update(['birth_date' => '2001-01-01']);
        $first = $this->draft(['program_uuid' => $senior->uuid, 'year_level' => 11]);
        $save = fn (TermEnrollment $enrollment, array $info) => $this->step($enrollment, 'student', $this->info($info));

        $save($first, ['first_name' => 'BEN', 'last_name' => 'bato', 'birth_date' => '2001-02-03'])->assertOnlyJsonValidationErrors('last_name')->assertSee($ben->student->student_number);
        $save($first, ['lrn' => '111111111111'])->assertOnlyJsonValidationErrors('lrn');
        // Of another school only its name is told.
        $save($first, ['first_name' => 'Cy', 'last_name' => 'Cruz', 'birth_date' => '2001-01-01'])->assertOnlyJsonValidationErrors('last_name')->assertSee('Far School')->assertDontSee($stranger->student->student_number);
        $save($first, ['lrn' => '222222222222'])->assertOk();

        $second = $this->draft(['program_uuid' => $senior->uuid, 'year_level' => 11]);
        $save($second, [])->assertOnlyJsonValidationErrors('last_name');
        $save($second, ['first_name' => 'Dan', 'lrn' => '222222222222'])->assertOnlyJsonValidationErrors('lrn');
        // Another birth date is someone else.
        $save($second, ['birth_date' => '2000-05-07'])->assertOk();

        // The same goes for the number of someone with a record.
        $old = $this->draft(['program_uuid' => $senior->uuid, 'year_level' => 11, 'student_type' => 'old', 'student_uuid' => $ben->uuid]);
        $save($old, ['lrn' => '222222222222'])->assertOnlyJsonValidationErrors('lrn');
        $save($old, ['lrn' => '111111111111'])->assertOk();
    }

    public function test_credits_of_a_transferee(): void
    {
        $school = ['name' => 'Other College', 'level' => '1st year', 'school_year' => '2025-2026'];
        $courses = collect(['Math', 'English'])->map(fn (string $title) => Course::create(['code' => $title, 'title' => $title]));
        $this->program->courses()->attach($courses);
        $foreign = Course::create(['code' => 'X', 'title' => 'Elsewhere']);
        $credit = fn (Course $course, array $more = []) => ['course_uuid' => $course->uuid, 'title' => 'Algebra', 'grade' => '1.75', 'units' => 3, ...$more];

        $new = $this->draft();
        $this->step($new, 'previous-school', [])->assertOnlyJsonValidationErrors(['name', 'level']);
        $this->step($new, 'previous-school', [...$school, 'credits' => [$credit($courses[0])]])->assertOnlyJsonValidationErrors('credits');
        foreach (['2025', '2025-2027', '2030-2031'] as $year) {
            $this->step($new, 'previous-school', [...$school, 'school_year' => $year])->assertOnlyJsonValidationErrors('school_year');
        }

        $enrollment = $this->draft(['student_type' => 'transferee']);
        $this->step($enrollment, 'previous-school', [...$school, 'credits' => [$credit($foreign)]])->assertOnlyJsonValidationErrors('credits.0.course_uuid');
        $this->step($enrollment, 'previous-school', [...$school, 'credits' => [$credit($courses[0]), $credit($courses[0])]])->assertOnlyJsonValidationErrors(['credits.0.course_uuid', 'credits.1.course_uuid']);
        $this->step($enrollment, 'previous-school', [...$school, 'credits' => [$credit($courses[0], ['title' => '', 'grade' => '', 'units' => 0.3])]])->assertOnlyJsonValidationErrors(['credits.0.title', 'credits.0.grade', 'credits.0.units']);
        $this->step($enrollment, 'previous-school', [...$school, 'credits' => [$credit($courses[0]), $credit($courses[1], ['units' => 2.5])]])->assertOk()
            ->assertJsonCount(2, 'data.credits')->assertJsonPath('data.credits.0', ['course' => ['uuid' => $courses[0]->uuid, 'code' => 'Math', 'title' => 'Math'], 'title' => 'Algebra', 'grade' => '1.75', 'units' => 3])->assertJsonPath('data.credits.1.units', 2.5);

        // Another program keeps the ones it has too, and someone new has none.
        $other = $this->program('BSCS');
        $other->courses()->attach($courses[1]);
        $this->step($enrollment, 'start', $this->start(['student_type' => 'transferee', 'program_uuid' => $other->uuid]))->assertOk()->assertJsonCount(1, 'data.credits')->assertJsonPath('data.credits.0.course.code', 'English');
        $this->step($enrollment, 'start', $this->start(['program_uuid' => $other->uuid]))->assertOk()->assertJsonCount(0, 'data.credits')->assertJsonPath('data.previous_school.name', 'Other College');
    }

    public function test_changing_the_first_step_clears_what_does_not_fit(): void
    {
        $enrollment = $this->filled();
        $this->step($enrollment, 'start', $this->start())->assertOk()->assertJsonPath('data.step', 5)->assertJsonCount(1, 'data.classes')->assertJsonPath('data.academic_status', 'irregular');
        $this->step($enrollment, 'start', $this->start(['year_level' => 2]))->assertOk()->assertJsonPath('data.step', 3)->assertJsonCount(0, 'data.classes')
            ->assertJsonPath('data.academic_status', null)->assertJsonPath('data.info.first_name', 'Ana')->assertJsonPath('data.to_follow_count', 4);
        $this->step($enrollment, 'subjects', ['academic_status' => 'irregular', 'class_uuids' => [$this->class->uuid]])->assertOk();
        // A transferee brings other papers.
        $this->step($enrollment, 'start', $this->start(['year_level' => 2, 'student_type' => 'transferee']))->assertOk()->assertJsonPath('data.step', 4)->assertJsonCount(1, 'data.classes')
            ->assertJsonPath('data.to_follow', $this->follows(['Birth certificate', 'Good moral certificate']));

        // It turns out they were here before. After that, someone else is chosen: then the papers go too.
        $this->documents($enrollment, ['documents' => [['title' => 'Birth certificate', 'file' => $this->pdf()]], 'to_follow' => $this->follows($enrollment->fresh()->student_type->documents())])->assertOk()->assertJsonPath('data.to_follow_count', 3);
        $path = $enrollment->fresh()->documents[0]['value'];
        $this->step($enrollment, 'start', $this->start(['student_type' => 'old', 'student_uuid' => $this->known()->uuid]))->assertOk()->assertJsonPath('data.step', 1)
            ->assertJsonPath('data.name', 'Ben Bato')->assertJsonCount(1, 'data.documents')->assertJsonCount(0, 'data.classes')->assertJsonPath('data.previous_school', null);
        $this->disk('local')->assertExists($path);
        $this->step($enrollment, 'start', $this->start(['student_type' => 'old', 'student_uuid' => User::factory()->student()->create()->uuid]))->assertOk()->assertJsonCount(0, 'data.documents');
        $this->disk('local')->assertMissing($path);
        $this->step($enrollment, 'start', $this->start())->assertOk()->assertJsonPath('data.info', null)->assertJsonPath('data.student', null);
    }

    public function test_required_documents_are_there_or_follow(): void
    {
        $enrollment = $this->draft();
        $rest = array_slice(self::NEW_PAPERS, 1);
        $this->documents($enrollment, ['to_follow' => $this->follows($rest)])->assertJsonPath('errors', ['documents' => ['Birth certificate: add the file, or a due date when it follows later.']]);
        $this->documents($enrollment, ['to_follow' => [...$this->follows(['Birth certificate'], '2026-06-30'), ...$this->follows($rest)]])->assertOnlyJsonValidationErrors('to_follow.0.due_on');
        $this->documents($enrollment, ['to_follow' => $this->follows(['ID photo', 'id photo'])])->assertOnlyJsonValidationErrors(['to_follow.0.title', 'to_follow.1.title']);
        $this->documents($enrollment, ['documents' => [['title' => 'Birth certificate', 'file' => $this->pdf('virus.exe')]]])->assertOnlyJsonValidationErrors('documents.0.file');
        // A file that is refused together with the rest doesn't stay behind.
        $this->documents($enrollment, ['documents' => [['title' => 'ID photo', 'file' => $this->pdf()]]])->assertOnlyJsonValidationErrors('documents');
        $this->assertSame([], $this->disk('local')->allFiles('documents'));

        // Today is the day at school: there it is 2 July already.
        $this->travelTo('2026-07-01 17:00:00');
        $this->documents($enrollment, ['to_follow' => $this->follows(self::NEW_PAPERS, '2026-07-01')])->assertUnprocessable();
        $this->documents($enrollment, ['to_follow' => $this->follows(self::NEW_PAPERS, '2026-07-02')])->assertOk();
        // Late ones can stay, but a new day has to come.
        $this->travelTo('2026-07-05 04:00:00');
        $this->documents($enrollment, ['documents' => [['title' => 'birth certificate', 'file' => $this->pdf()]], 'to_follow' => $this->follows(self::NEW_PAPERS, '2026-07-02')])->assertOk()->assertJsonPath('data.to_follow_count', 3);
        $this->documents($enrollment, ['to_follow' => $this->follows($rest, '2026-07-03')])->assertOnlyJsonValidationErrors(['to_follow.0.due_on', 'to_follow.1.due_on', 'to_follow.2.due_on']);
    }

    public function test_documents_can_come_after_it_was_submitted(): void
    {
        $enrollment = $this->approved();
        $this->documents($enrollment, ['documents' => [['title' => 'Report card', 'file' => $this->pdf()]]])->assertOk()->assertJsonPath('data.to_follow_count', 3)->assertJsonPath('data.status', 'paid');
        $this->act($enrollment, 'enroll', ['email' => 'ana@enj.example'])->assertOk();
        $old = $enrollment->fresh()->documents[0];
        $this->documents($enrollment, ['removed_documents' => [$old['id']]])->assertOnlyJsonValidationErrors('documents');
        $this->disk('local')->assertExists($old['value']);

        // Another file takes its place, and the last ones arrive.
        $this->documents($enrollment, ['removed_documents' => [$old['id']], 'documents' => array_map(fn (string $title) => ['title' => $title, 'file' => $this->pdf()], self::NEW_PAPERS), 'to_follow' => ''])
            ->assertOk()->assertJsonCount(4, 'data.documents')->assertJsonPath('data.to_follow', [])->assertJsonPath('data.to_follow_due', null);
        $this->disk('local')->assertMissing($old['value']);
        $this->assertCount(4, $this->disk('local')->allFiles('documents'));
    }

    public function test_submitting_checks_every_step_again(): void
    {
        $empty = $this->draft();
        $errors = $this->act($empty, 'submit')->assertUnprocessable()->json('errors');
        $this->assertSame(['student', 'previous_school', 'subjects', 'documents'], array_keys($errors));
        $this->assertSame([['Fill in the student info.'], 4], [$errors['student'], count($errors['documents'])]);
        $this->assertSame('draft', $empty->fresh()->status->value);

        $enrollment = $this->filled();
        $this->term()->update(['is_open' => false]);
        $this->class->delete();
        $errors = $this->act($enrollment, 'submit')->assertUnprocessable()->json('errors');
        $this->assertSame(['start', 'subjects'], array_keys($errors));

        // Not everything about an old student was known.
        $this->term()->update(['is_open' => true]);
        $old = $this->draft(['student_type' => 'old', 'student_uuid' => User::factory()->student()->create()->uuid]);
        $this->assertContains('Choose the sex.', $this->act($old, 'submit')->json('errors.student'));
    }

    public function test_returning_and_deleting(): void
    {
        $enrollment = $this->filled();
        $this->act($enrollment, 'return', ['note' => 'Too early'])->assertConflict();
        $this->act($enrollment, 'approve')->assertConflict();
        $this->act($enrollment, 'enroll', ['email' => 'ana@enj.example'])->assertConflict();
        $this->act($enrollment, 'submit')->assertOk();
        $this->act($enrollment, 'submit')->assertConflict();
        $this->step($enrollment, 'start', $this->start())->assertConflict()->assertJsonPath('message', 'This enrollment was submitted. Return it for correction to change it.');
        $this->act($enrollment, 'return')->assertJsonPath('errors', ['note' => ['Enter what has to be corrected.']]);
        $this->act($enrollment, 'return', ['note' => 'Check the name'])->assertOk()->assertJsonPath('data.status', 'returned')->assertJsonPath('data.can_change', true);
        $this->step($enrollment, 'student', $this->info(['first_name' => 'Anna']))->assertOk();
        $this->act($enrollment, 'submit')->assertOk()->assertJsonPath('data.return_note', 'Check the name');
        $this->act($enrollment, 'approve')->assertOk()->assertJsonPath('data.return_note', null);
        $this->act($enrollment, 'return', ['note' => 'After all'])->assertOk()->assertJsonPath('data.approved_by', null)->assertJsonPath('data.approved_at', null);

        $this->documents($enrollment, ['documents' => [['title' => 'ID photo', 'file' => $this->pdf()]]])->assertOk();
        $this->deleteJson(self::API."/{$enrollment->uuid}")->assertNoContent();
        $this->deleteJson(self::API."/{$enrollment->uuid}")->assertNotFound();
        $this->assertSame([], $this->disk('local')->allFiles('documents'));
        $this->assertDatabaseCount('term_enrollment_classes', 0);
    }

    public function test_enrolling_is_all_or_nothing(): void
    {
        $enrollment = $this->approved();
        $this->act($enrollment, 'enroll', ['email' => $this->registrar->email])->assertJsonPath('errors', ['email' => ['This email address is already used.']]);
        $this->term()->update(['is_open' => false]);
        $this->act($enrollment, 'enroll', ['email' => 'ana@enj.example'])->assertOnlyJsonValidationErrors('term_uuid');
        $this->term()->update(['is_open' => true]);

        // Somebody added the same person another way.
        $twin = User::factory()->student()->create(['first_name' => 'Ana', 'last_name' => 'Lopez']);
        $twin->student->update(['birth_date' => '2000-05-06']);
        $this->act($enrollment, 'enroll', ['email' => 'ana@enj.example'])->assertOnlyJsonValidationErrors('last_name');
        $twin->delete();

        $this->class->delete();
        $this->act($enrollment, 'enroll', ['email' => 'ana@enj.example'])->assertOnlyJsonValidationErrors('subjects');
        $this->assertDatabaseMissing('users', ['email' => 'ana@enj.example']);
        $this->assertSame(EnrollmentStatus::Paid, $enrollment->fresh()->status);
    }

    public function test_a_student_who_moved_is_only_enrolled_by_someone_of_both_schools(): void
    {
        $ben = $this->known();
        $enrollment = $this->approved(['student_type' => 'old', 'student_uuid' => $ben->uuid], ['first_name' => 'Ben', 'last_name' => 'Bato', 'birth_date' => '2001-02-03']);
        $ben->student->update(['school_id' => School::create(['name' => 'Far School', 'code' => 'FAR'])->id]);
        $this->act($enrollment, 'enroll')->assertForbidden()->assertSee('Far School');
        $this->actingAs(User::factory()->admin()->create());
        $this->act($enrollment, 'enroll')->assertOk();
        $this->assertSame($enrollment->school_id, $ben->student()->value('school_id'));
    }

    public function test_when_two_people_save_at_once_the_database_refuses_the_second(): void
    {
        // The checks can't see what someone else is saving right now, so this is what the second one gets.
        $service = app(TermEnrollmentService::class);
        $refuse = fn (\Closure $save) => (new \ReflectionMethod($service, 'refuseTaken'))->invoke($service, $save);
        $ben = $this->known(['lrn' => '111111111111']);
        $enrollment = $this->draft(['student_type' => 'old', 'student_uuid' => $ben->uuid]);
        $copy = ['student_id' => $ben->id, ...$enrollment->only(['term_id', 'school_id', 'program_id', 'student_type'])];
        $cases = [
            'student_uuid' => fn () => TermEnrollment::create($copy),
            'email' => fn () => User::factory()->create(['email' => $ben->email]),
            'lrn' => fn () => User::factory()->student()->create()->student->update(['lrn' => '111111111111']),
        ];
        foreach ($cases as $field => $save) {
            try {
                $refuse(fn () => DB::transaction($save));
                $this->fail("Nobody refused the {$field}.");
            } catch (ValidationException $problem) {
                $this->assertSame([$field], array_keys($problem->errors()));
            }
        }
        $this->expectException(UniqueConstraintViolationException::class);
        $refuse(fn () => DB::transaction(fn () => Course::create(['code' => 'C1', 'title' => 'One']) && Course::create(['code' => 'C1', 'title' => 'Two'])));
    }

    public function test_the_list_and_its_counts(): void
    {
        $this->draft();
        $this->filled();
        $ben = $this->known();
        $this->draft(['student_type' => 'old', 'student_uuid' => $ben->uuid, 'term_uuid' => $this->term('Semester 2', '2026-11-01')->uuid]);
        $list = fn (string $query) => $this->getJson(self::API."?{$query}")->assertOk();

        $list('')->assertJsonCount(3, 'data')->assertJsonPath('meta.total', 3)->assertJsonPath('meta.counts', ['draft' => 3, 'pending' => 0, 'returned' => 0, 'approved' => 0, 'paid' => 0, 'enrolled' => 0])
            ->assertJsonMissingPath('data.0.info')->assertJsonMissingPath('data.0.documents')->assertJsonMissingPath('data.0.credits');
        $this->act(TermEnrollment::where('step', 5)->firstOrFail(), 'submit')->assertOk();
        $list('status=pending')->assertJsonCount(1, 'data')->assertJsonPath('meta.counts.draft', 2)->assertJsonPath('data.0.to_follow_count', 4);
        $list('search=lopez%20ana')->assertJsonCount(1, 'data')->assertJsonPath('meta.counts.draft', 0);
        $list("search={$ben->student->student_number}")->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Ben Bato');
        $list('search=%25')->assertJsonCount(0, 'data');
        $list("term={$this->term('Semester 2')->uuid}")->assertJsonCount(1, 'data');
        $list("school={$this->registrar->personel->schools[0]->uuid}")->assertJsonCount(3, 'data');
        $list('status=&term=&school=&search=')->assertJsonCount(3, 'data');
        $this->getJson(self::API.'?status=gone')->assertUnprocessable();
    }

    public function test_it_takes_few_queries(): void
    {
        foreach (range(1, 6) as $number) {
            $this->draft(['student_type' => 'old', 'student_uuid' => User::factory()->student()->create()->uuid]);
        }
        DB::enableQueryLog();
        $this->getJson(self::API)->assertJsonCount(6, 'data');
        $this->assertLessThan(15, count(DB::getQueryLog()));

        $enrollment = $this->filled();
        DB::flushQueryLog();
        $this->getJson(self::API."/{$enrollment->uuid}")->assertOk();
        $this->assertLessThan(30, count(DB::getQueryLog()));
    }

    public function test_nothing_of_it_is_in_other_answers(): void
    {
        $ben = $this->known(['lrn' => '111111111111', 'guardian_name' => 'May Bato']);
        foreach ([$this->registrar, User::factory()->admin()->create(), $ben] as $viewer) {
            $this->actingAs($viewer);
            foreach (["/api/profiles/{$ben->uuid}", '/api/auth/me', ...($viewer->is($ben) ? [] : ["/api/users/{$ben->uuid}", '/api/users'])] as $path) {
                $this->getJson($path)->assertOk()->assertDontSee('2001-02-03')->assertDontSee('111111111111')->assertDontSee('May Bato')->assertDontSee('ben@home.example');
            }
        }
    }

    public function test_the_account_form_keeps_the_details_of_a_student(): void
    {
        $ben = $this->known(['lrn' => '111111111111']);
        $before = $ben->student->only(['birth_date', 'sex', 'address', 'phone', 'personal_email', 'lrn']);
        $this->putJson("/api/users/{$ben->uuid}", ['first_name' => 'Benny', 'phone' => '', 'birth_date' => null])->assertOk();
        $this->putJson("/api/users/{$ben->uuid}", ['phone' => '0977 117 1914'])->assertOnlyJsonValidationErrors('phone');
        $this->assertEquals($before, $ben->student()->first()->only(array_keys($before)));

        $this->actingAs(User::factory()->admin()->create());
        $teacher = User::factory()->teacher()->create();
        $this->putJson("/api/users/{$teacher->uuid}", ['phone' => '0977 117 1914', 'birth_date' => '1990-01-02'])->assertOk()->assertJsonPath('data.birth_date', '1990-01-02')->assertJsonPath('data.phone', '+639771171914');
    }

    public function test_terms_with_enrollments_stay_and_files_go_with_the_account(): void
    {
        $enrollment = $this->draft(['student_type' => 'old', 'student_uuid' => $this->known()->uuid, 'term_uuid' => $this->term('Semester 2', '2026-11-01')->uuid]);
        $this->documents($enrollment, ['documents' => [['title' => 'Birth certificate', 'file' => $this->pdf()]]])->assertOk();
        $this->actingAs(User::factory()->admin()->create())->deleteJson("/api/terms/{$this->term('Semester 2')->uuid}")->assertUnprocessable()->assertJsonPath('message', 'This term has enrollments. Close it instead, so everything is kept.');

        app(UserService::class)->deleteUser(User::findOrFail($enrollment->student_id));
        $this->assertDatabaseCount('term_enrollments', 0);
        $this->assertSame([], $this->disk('local')->allFiles('documents'));
        $this->deleteJson("/api/terms/{$this->term('Semester 2')->uuid}")->assertNoContent();
        $this->assertNull(Term::firstWhere('name', 'Semester 2'));
    }

    /** "down", or "answer lost" when it makes the account but the answer never arrives. */
    private ?string $microsoftProblem = null;

    /** With a domain in the settings. Microsoft knows the accounts in $taken already, by email. */
    private function fakeMicrosoft(array &$taken): void
    {
        config(['services.microsoft' => ['tenant' => 'enj-tenant', 'client_id' => 'client', 'client_secret' => 'secret', 'domain' => 'Students.enj.example']]);
        Http::preventStrayRequests();
        Http::fake([
            'login.microsoftonline.com/enj-tenant/*' => fn () => $this->microsoftProblem === 'down' ? throw new ConnectionException('Timed out') : Http::response(['access_token' => 'token']),
            'graph.microsoft.com/v1.0/users' => function (HttpRequest $request) use (&$taken) {
                $email = $request['userPrincipalName'];
                if (isset($taken[$email])) {
                    return Http::response(['error' => ['code' => 'Request_BadRequest', 'message' => 'Another object with the same value for property userPrincipalName already exists.']], 400);
                }
                $taken[$email] = ['id' => 'ms-'.count($taken), 'employeeId' => $request['employeeId'], 'createdDateTime' => now()->toIso8601ZuluString(), 'sent' => $request->data()];
                throw_if($this->microsoftProblem === 'answer lost', ConnectionException::class, 'Timed out');

                return Http::response(['id' => $taken[$email]['id']], 201);
            },
            'graph.microsoft.com/v1.0/users/*' => function (HttpRequest $request) use (&$taken) {
                $found = $taken[rawurldecode(basename(parse_url($request->url(), PHP_URL_PATH)))] ?? null;

                return $found ? Http::response(Arr::only($found, ['id', 'employeeId', 'createdDateTime'])) : Http::response([], 404);
            },
        ]);
    }

    public function test_someone_new_gets_a_microsoft_account(): void
    {
        $taken = ['maria.delacruz@students.enj.example' => ['id' => 'someone-else', 'employeeId' => null, 'createdDateTime' => '2020-01-01T00:00:00Z']];
        $this->fakeMicrosoft($taken);
        // This one is taken here.
        User::factory()->teacher()->create(['email' => 'maria.delacruz2@students.enj.example']);
        $enrollment = $this->approved([], ['first_name' => 'María', 'last_name' => 'Dela Cruz']);
        $this->getJson(self::API."/{$enrollment->uuid}")->assertJsonPath('data.makes_microsoft', true);

        // What someone sends as email doesn't count.
        $answer = $this->act($enrollment, 'enroll', ['email' => 'boss@enj.example'])->assertOk()->assertJsonPath('data.student.email', 'maria.delacruz3@students.enj.example')
            ->assertJsonPath('data.student.awaits_microsoft', false)->assertJsonPath('data.makes_microsoft', false)->assertJsonPath('microsoft_account.email', 'maria.delacruz3@students.enj.example')->json();
        $password = $answer['microsoft_account']['password'];
        $this->assertMatchesRegularExpression('/^[A-Z][a-z]{3}-\d{4}-[a-z]{4}$/', $password);
        $user = User::firstWhere('uuid', $answer['data']['student']['uuid']);
        $this->assertSame(['ms-1', null, null], [$user->microsoft_id, $user->student->microsoft_password, $user->password]);
        $this->assertSame([
            'accountEnabled' => true, 'displayName' => 'María Dela Cruz', 'givenName' => 'María', 'surname' => 'Dela Cruz', 'userPrincipalName' => 'maria.delacruz3@students.enj.example',
            'mailNickname' => 'maria.delacruz3', 'employeeId' => $user->student->student_number, 'usageLocation' => 'PH', 'passwordProfile' => ['forceChangePasswordNextSignIn' => true, 'password' => $password],
        ], $taken['maria.delacruz3@students.enj.example']['sent']);

        // The password is shown once, and an account is made once.
        $this->assertStringNotContainsString($password, $this->getJson(self::API."/{$enrollment->uuid}")->assertOk()->content());
        $this->act($enrollment, 'microsoft-account')->assertConflict();
        $this->assertCount(2, $taken);
    }

    public function test_a_microsoft_account_can_be_made_later(): void
    {
        $taken = [];
        $this->fakeMicrosoft($taken);
        $enrollment = $this->approved();
        $this->microsoftProblem = 'down';

        // They are enrolled, only the account is missing.
        $student = $this->act($enrollment, 'enroll')->assertOk()->assertJsonPath('data.status', 'enrolled')->assertJsonPath('microsoft_account', null)
            ->assertJsonPath('data.student.awaits_microsoft', true)->assertJsonPath('data.student.email', 'ana.lopez@students.enj.example')->json('data.student');
        $user = User::firstWhere('uuid', $student['uuid']);
        $kept = DB::table('students')->where('user_id', $user->id)->value('microsoft_password');
        $this->assertStringNotContainsString($user->student->microsoft_password, $kept);
        $this->assertArrayNotHasKey('microsoft_password', $user->toArray()['student']);
        $this->act($enrollment, 'microsoft-account')->assertStatus(503)->assertJsonPath('message', "Microsoft can't be reached right now. Try again in a few minutes.");

        $this->microsoftProblem = 'answer lost';
        $this->act($enrollment, 'microsoft-account')->assertStatus(503);
        $this->microsoftProblem = null;
        // The one that was made is used, not a second one.
        $this->act($enrollment, 'microsoft-account')->assertOk()->assertJsonPath('microsoft_account', ['email' => 'ana.lopez@students.enj.example', 'password' => $user->student->microsoft_password])
            ->assertJsonPath('data.student.awaits_microsoft', false);
        $this->assertSame(['ms-0', 1], [$user->fresh()->microsoft_id, count($taken)]);
    }

    /** Whoever types another school email chose an account that exists. */
    public function test_changing_the_email_means_no_account_has_to_be_made(): void
    {
        $taken = [];
        $this->fakeMicrosoft($taken);
        $this->microsoftProblem = 'down';
        $enrollment = $this->approved();
        $uuid = $this->act($enrollment, 'enroll')->assertOk()->json('data.student.uuid');
        $user = User::firstWhere('uuid', $uuid);
        app(UserService::class)->updateUser($user, ['email' => $user->email], $this->registrar);
        $this->assertTrue($user->fresh()->student->awaitsMicrosoft());
        app(UserService::class)->updateUser($user, ['email' => 'ana@enj.example'], $this->registrar);
        $this->assertFalse($user->fresh()->student->awaitsMicrosoft());
        $this->act($enrollment, 'microsoft-account')->assertConflict();
    }
}

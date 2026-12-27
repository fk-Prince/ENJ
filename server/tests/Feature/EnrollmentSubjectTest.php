<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseClass;
use App\Models\Program;
use App\Models\Room;
use App\Models\School;
use App\Models\Term;
use App\Models\TermEnrollment;
use App\Models\User;
use App\Service\EnrollmentSubjectService;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Step 4 of an enrollment. The other steps are in TermEnrollmentTest. */
class EnrollmentSubjectTest extends TestCase
{
    private Program $bsit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bsit = Program::create(['name' => 'BS Information Technology', 'code' => 'BSIT', 'level' => 'college', 'years' => 4]);
    }

    public function test_the_registrar_gets_everything_to_choose_from(): void
    {
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        $teacher = User::factory()->teacher()->create(['first_name' => 'Maria', 'last_name' => 'Santos']);
        [$one, $two, $math] = [$this->subject('Computer Programming 1'), $this->subject('Computer Programming 2'), $this->subject('Mathematics', 1.5)];
        $two->prerequisites()->attach($one);
        $a = $this->section($one, '1A', [[3, '13:00', '14:30'], [1, '08:00', '09:30', 'Room 3']]);
        $a->update(['teacher_id' => $teacher->id]);
        [$b, $mathA, $second] = [$this->section($one, '1B'), $this->section($math, '1A'), $this->section($two, '2A')];
        // None of these can be chosen.
        $this->section($this->subject('Gone', active: false), '1A');
        $this->section(Course::create(['code' => 'OTHER', 'title' => 'Other Program']), '1A');
        $this->section($math, '1C', school: $far);
        $this->section($math, '1D', term: $this->term('2025-2026', '2025-06-01', false));

        $this->actingAs($this->registrar());
        $data = $this->getJson($this->url($this->enrollment()))->assertOk()->json('data');
        $this->assertSame([
            ['code' => '1A', 'units' => 4.5, 'class_uuids' => [$a->uuid, $mathA->uuid], 'is_full' => false, 'places' => null],
            ['code' => '1B', 'units' => 3, 'class_uuids' => [$b->uuid], 'is_full' => false, 'places' => null],
        ], $data['sections']);
        $this->assertSame([$a->uuid, $b->uuid, $second->uuid, $mathA->uuid], array_column($data['classes'], 'uuid'));
        $this->assertSame([
            'uuid' => $a->uuid, 'code' => '1A',
            'course' => ['uuid' => $one->uuid, 'code' => $one->code, 'title' => 'Computer Programming 1', 'units' => 3, 'prerequisites' => []],
            'teacher' => 'Maria Santos',
            'schedules' => [
                ['day' => 1, 'starts_at' => '08:00', 'ends_at' => '09:30', 'room' => 'Room 3', 'room_uuid' => Room::sole()->uuid],
                ['day' => 3, 'starts_at' => '13:00', 'ends_at' => '14:30', 'room' => null, 'room_uuid' => null],
            ],
            'taken' => 0, 'max_students' => null, 'is_full' => false,
        ], $data['classes'][0]);
        $this->assertSame([['uuid' => $one->uuid, 'code' => $one->code, 'title' => 'Computer Programming 1']], $data['classes'][2]['course']['prerequisites']);
        $this->assertNull($data['classes'][1]['teacher']);
        // Also the ones without a class: a subject of another school can count as them.
        $this->subject('Without A Class');
        $courses = $this->getJson($this->url($this->enrollment(['term_id' => $this->term('2027-2028', '2027-06-01')->id])))->assertOk()->json('data.courses');
        $this->assertSame(['Computer Programming 1', 'Computer Programming 2', 'Mathematics', 'Without A Class'], array_column($courses, 'title'));
        $this->assertSame([false, false, false, false], array_column($courses, 'is_full'));
        $this->assertSame([24, ['status' => 'regular', 'reasons' => []], []], [$data['max_units'], $data['suggestion'], $data['earlier']]);

        // Without years, like in Tech-Voc, every section can be chosen.
        $this->getJson($this->url($this->enrollment(['year_level' => null])))->assertJsonPath('data.sections.*.code', ['1A', '1B', '2A']);
    }

    public function test_many_classes_take_few_queries(): void
    {
        $this->actingAs($this->registrar());
        $enrollment = $this->enrollment(['student_id' => User::factory()->student('college', 1)->create()->id]);
        $count = function () use ($enrollment) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson($this->url($enrollment))->assertOk();
            $this->postJson($this->url($enrollment, '/check'), ['class_uuids' => CourseClass::pluck('uuid')->all()])->assertOk();

            return count(DB::getQueryLog());
        };
        $add = fn (int $number) => $this->section(tap($this->subject("Subject {$number}", 1), fn (Course $course) => $course->prerequisites()->attach($this->subject("Before {$number}"))), '1A', [[1, '08:00', '09:00']]);
        $add(1);
        $few = $count();
        array_map($add, range(2, 12));
        $this->assertSame($few, $count());
    }

    public function test_a_regular_student_gets_the_whole_section(): void
    {
        [$one, $math] = [$this->section($this->subject('Computer Programming 1'), '1A'), $this->section($this->subject('Mathematics'), '1A')];
        $this->section($this->subject('Databases'), '2A');
        $enrollment = $this->enrollment();
        $this->actingAs($this->registrar());
        $save = fn (array $data) => $this->putJson($this->url($enrollment), $data);

        $save([])->assertJsonPath('errors.academic_status.0', 'Choose regular or irregular.');
        $save(['academic_status' => 'regular'])->assertJsonPath('errors.section.0', 'Choose a section.');
        foreach (['1Z', '2A', '1a'] as $code) {
            $save(['academic_status' => 'regular', 'section' => $code])->assertJsonPath('errors.section.0', 'Choose a section from the list.');
        }
        // Which classes those are, isn't up to the website.
        $save(['academic_status' => 'regular', 'section' => '1A', 'class_uuids' => ['nothing'], 'override_reason' => 'Not needed'])->assertOk()
            ->assertJsonPath('data.section', '1A')->assertJsonPath('data.academic_status', 'regular')->assertJsonPath('data.step', 4)
            ->assertJsonPath('data.override_reason', null)->assertJsonPath('data.problems', [])->assertJsonPath('data.classes.*.uuid', [$one->uuid, $math->uuid]);
        // Nobody is in a class yet.
        $this->assertDatabaseCount('enrollments', 0);

        $save(['academic_status' => 'irregular', 'class_uuids' => [$math->uuid]])->assertOk()
            ->assertJsonPath('data.section', null)->assertJsonPath('data.classes.*.uuid', [$math->uuid]);
        // A later step stays the furthest one.
        $enrollment->refresh()->update(['step' => 5]);
        $save(['academic_status' => 'regular', 'section' => '1A'])->assertOk()->assertJsonPath('data.step', 5);
    }

    public function test_an_irregular_student_gets_chosen_classes(): void
    {
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        $programming = $this->subject('Computer Programming 1');
        [$a, $b] = [$this->section($programming, '1A'), $this->section($programming, '1B')];
        $wrong = [
            $this->section($programming, '1A', school: $far), $this->section($programming, '1A', term: $this->term('Semester 2', '2026-11-01')),
            $this->section($this->subject('Gone', active: false), '1A'), $this->section(Course::create(['code' => 'OTHER', 'title' => 'Other']), '1A'),
        ];
        $enrollment = $this->enrollment();
        $this->actingAs($this->registrar());
        $save = fn (array $uuids) => $this->putJson($this->url($enrollment), ['academic_status' => 'irregular', 'class_uuids' => $uuids]);

        $save([])->assertJsonPath('errors.class_uuids.0', 'Choose at least one class.');
        $save(['nothing'])->assertJsonValidationErrors('class_uuids.0');
        $save([$a->uuid, $b->uuid])->assertJsonPath('errors.class_uuids.0', 'Choose only one class of each course.');
        foreach ($wrong as $class) {
            $save([$class->uuid])->assertJsonPath('errors.class_uuids.0', "Some of these classes can't be chosen anymore. Choose them again.");
            $this->check($enrollment, [$class])->assertJsonValidationErrors('class_uuids');
        }
        $this->assertDatabaseCount('term_enrollment_classes', 0);
        $save([$b->uuid])->assertOk()->assertJsonPath('data.classes.0.code', '1B');
        $this->check($enrollment, [])->assertOk()->assertExactJson(['data' => ['units' => 0, 'problems' => []]]);
    }

    public function test_prerequisites_are_checked(): void
    {
        [$one, $two, $math] = [$this->subject('Computer Programming 1'), $this->subject('Computer Programming 2'), $this->subject('Mathematics')];
        $two->prerequisites()->attach([$one->id, $math->id]);
        [$oneA, $twoA] = [$this->section($one, '1A'), $this->section($two, '1A')];
        $student = User::factory()->student('college', 1)->create();
        $enrollment = $this->enrollment(['student_id' => $student->id]);
        $this->actingAs($this->registrar());
        $text = fn (array $classes = []) => $this->check($enrollment, $classes ?: [$twoA])->assertOk()->json('data.problems.0.text');
        $both = 'Computer Programming 2 needs Computer Programming 1 and Mathematics first.';

        // Also for someone new, and when it is taken in the same term.
        $this->assertSame($both, $this->check($this->enrollment(), [$twoA])->assertJsonCount(1, 'data.problems')->json('data.problems.0.text'));
        $this->check($enrollment, [$oneA, $twoA])->assertJsonPath('data.units', 6)->assertJsonPath('data.problems', [['kind' => 'prerequisite', 'text' => $both, 'class_uuids' => [$twoA->uuid]]]);

        // Being in a class isn't enough, somebody has to say how it ended.
        $last = $this->term('2025-2026', '2025-06-01', false);
        $this->section($math, '1A', term: $last, student: $student);
        $this->assertSame('Computer Programming 2 needs Computer Programming 1 first. Computer Programming 2 needs Mathematics, but no result is recorded yet.', $text());
        $this->record($enrollment, $math, $last, 'failed')->assertNoContent();
        $this->assertSame($both, $text());
        $this->record($enrollment, $math, $last, 'passed')->assertNoContent();
        $this->assertSame('Computer Programming 2 needs Computer Programming 1 first.', $text());
        $this->credit($enrollment, $one);
        $this->assertNull($text());
        // What someone else passed or brought doesn't count.
        $this->assertSame($both, $this->check($this->enrollment(), [$twoA])->json('data.problems.0.text'));
    }

    public function test_credits_of_an_earlier_enrollment_count_once_it_is_done(): void
    {
        [$one, $two] = [$this->subject('Computer Programming 1'), $this->subject('Computer Programming 2')];
        $two->prerequisites()->attach($one);
        $twoA = $this->section($two, '1A');
        $student = User::factory()->student('college', 1)->create();
        $before = $this->enrollment(['student_id' => $student->id, 'student_type' => 'transferee', 'status' => 'pending', 'term_id' => $this->term('2025-2026', '2025-06-01', false)->id]);
        $this->credit($before, $one);
        $enrollment = $this->enrollment(['student_id' => $student->id]);
        $this->actingAs($this->registrar());

        $this->check($enrollment, [$twoA])->assertJsonPath('data.problems.0.kind', 'prerequisite');
        $before->update(['status' => 'enrolled']);
        $this->check($enrollment, [$twoA])->assertJsonPath('data.problems', []);
        $this->getJson($this->url($enrollment))->assertJsonPath('data.suggestion', ['status' => 'irregular', 'reasons' => ['1 subject of another school is credited.']]);
    }

    public function test_a_subject_is_only_taken_again_after_failing(): void
    {
        [$one, $two] = [$this->subject('Computer Programming 1'), $this->subject('Computer Programming 2')];
        $two->prerequisites()->attach($one);
        [$oneA, $twoA] = [$this->section($one, '1A'), $this->section($two, '1A')];
        $student = User::factory()->student('college', 1)->create();
        $last = $this->term('2025-2026', '2025-06-01', false);
        $this->section($one, '1A', term: $last, student: $student);
        $enrollment = $this->enrollment(['student_id' => $student->id]);
        $this->actingAs($this->registrar());

        $this->record($enrollment, $one, $last, 'failed')->assertNoContent();
        $this->check($enrollment, [$oneA])->assertJsonPath('data.problems', []);
        $this->record($enrollment, $one, $last, 'passed')->assertNoContent();
        $this->check($enrollment, [$oneA])->assertJsonPath('data.problems', [['kind' => 'passed', 'text' => 'Computer Programming 1 was passed already.', 'class_uuids' => [$oneA->uuid]]]);
        // It is said once for a course, so not also that something else comes first.
        $this->credit($enrollment, $two);
        $this->check($enrollment, [$twoA])->assertJsonPath('data.problems.*.text', ['Computer Programming 2 is credited already.']);
    }

    public function test_classes_at_the_same_time_are_a_problem(): void
    {
        $intro = $this->section($this->subject('Introduction to Computing'), '1A', [[1, '08:00', '10:00'], [3, '08:00', '10:00'], [5, '11:00', '14:00']]);
        $talk = $this->section($this->subject('Purposive Communication'), '1A', [[1, '09:00', '10:30']]);
        $after = $this->section($this->subject('Ethics'), '1A', [[1, '10:00', '11:00'], [2, '08:00', '10:00']]);
        $often = $this->section($this->subject('Mathematics'), '1B', [[1, '07:00', '09:00'], [3, '07:00', '09:00'], [5, '11:30', '13:00']]);
        $never = $this->section($this->subject('Research'), '1A');
        $enrollment = $this->enrollment();
        $this->actingAs($this->registrar());

        $this->check($enrollment, [$intro, $talk])->assertJsonPath('data.problems', [[
            'kind' => 'schedule', 'text' => 'Introduction to Computing 1A and Purposive Communication 1A overlap on Monday, 9:00-10:00 AM.', 'class_uuids' => [$intro->uuid, $talk->uuid],
        ]]);
        // Right after each other is fine, and so is a class without times.
        $this->check($enrollment, [$intro, $after, $never])->assertJsonPath('data.problems', []);
        $this->check($enrollment, [$intro, $often])->assertJsonPath('data.problems.*.text', ['Introduction to Computing 1A and Mathematics 1B overlap on Monday and Wednesday, 8:00-9:00 AM, and on Friday, 11:30 AM-1:00 PM.']);
        $this->check($enrollment, [$intro, $talk, $after])->assertJsonCount(2, 'data.problems');
    }

    public function test_the_most_units_are_checked(): void
    {
        $classes = array_map(fn (int $number) => $this->section($this->subject("Subject {$number}"), '1A'), range(1, 9));
        $enrollment = $this->enrollment();
        $this->actingAs($this->registrar());

        $this->check($enrollment, array_slice($classes, 0, 8))->assertJsonPath('data', ['units' => 24, 'problems' => []]);
        $this->check($enrollment, $classes)->assertJsonPath('data.units', 27)->assertJsonPath('data.problems', [[
            'kind' => 'units', 'text' => 'These subjects are 27 units. The most for BS Information Technology is 24.', 'class_uuids' => array_column($classes, 'uuid'),
        ]]);
        $classes[8]->course->update(['units' => 0.5]);
        $this->check($enrollment, $classes)->assertJsonPath('data.problems.0.text', 'These subjects are 24.5 units. The most for BS Information Technology is 24.');
    }

    public function test_problems_need_a_reason(): void
    {
        [$one, $two] = [$this->subject('Computer Programming 1'), $this->subject('Computer Programming 2')];
        $two->prerequisites()->attach($one);
        [$oneA, $twoA] = [$this->section($one, '1A'), $this->section($two, '1A')];
        $enrollment = $this->enrollment();
        $this->actingAs($this->registrar());
        $save = fn (array $data) => $this->putJson($this->url($enrollment), $data);

        foreach ([['academic_status' => 'regular', 'section' => '1A'], ['academic_status' => 'irregular', 'class_uuids' => [$twoA->uuid]]] as $choice) {
            $save($choice)->assertStatus(422)->assertJsonPath('errors', ['override_reason' => ['Choose other subjects, or enter why this is allowed.']]);
            $save([...$choice, 'override_reason' => '  '])->assertJsonValidationErrors('override_reason');
            $save([...$choice, 'override_reason' => 'The dean allows it.'])->assertOk()->assertJsonPath('data.override_reason', 'The dean allows it.')->assertJsonPath('data.problems.0.kind', 'prerequisite');
        }
        $save(['academic_status' => 'irregular', 'class_uuids' => [$oneA->uuid], 'override_reason' => 'The dean allows it.'])->assertOk()->assertJsonPath('data.override_reason', null);
    }

    public function test_the_suggestion_comes_from_failed_and_credited_subjects(): void
    {
        [$one, $math] = [$this->subject('Computer Programming 1'), $this->subject('Mathematics')];
        $student = User::factory()->student('college', 1)->create();
        [$older, $last] = [$this->term('2024-2025', '2024-06-01', false), $this->term('2025-2026', '2025-06-01', false)];
        $this->section($one, '1A', term: $older, student: $student);
        $this->section($one, '1A', term: $last, student: $student);
        // This term isn't earlier.
        $this->section($math, '1A', student: $student);
        $enrollment = $this->enrollment(['student_id' => $student->id]);
        $this->actingAs($this->registrar());
        $row = fn (Term $term, ?string $result) => ['course' => ['uuid' => $one->uuid, 'code' => $one->code, 'title' => 'Computer Programming 1'], 'term' => ['uuid' => $term->uuid, 'name' => $term->name], 'result' => $result];

        $this->record($enrollment, $one, $older, 'failed')->assertNoContent();
        $this->getJson($this->url($enrollment))->assertJsonPath('data.earlier', [$row($last, null), $row($older, 'failed')])
            ->assertJsonPath('data.suggestion', ['status' => 'irregular', 'reasons' => ['Failed Computer Programming 1 in 2024-2025.']]);
        // Passed the second time.
        $this->record($enrollment, $one, $last, 'passed')->assertNoContent();
        $this->getJson($this->url($enrollment))->assertJsonPath('data.suggestion', ['status' => 'regular', 'reasons' => []]);

        $this->credit($enrollment, $math);
        $this->credit($enrollment, $this->subject('Ethics'));
        $this->getJson($this->url($enrollment))->assertJsonPath('data.suggestion', ['status' => 'irregular', 'reasons' => ['2 subjects of another school are credited.']]);
    }

    public function test_results_are_only_for_subjects_they_took(): void
    {
        [$one, $math] = [$this->subject('Computer Programming 1'), $this->subject('Mathematics')];
        $student = User::factory()->student('college', 1)->create();
        $last = $this->term('2025-2026', '2025-06-01', false);
        $this->section($one, '1A', term: $last, student: $student);
        $this->section($math, '1A', student: $student);
        $enrollment = $this->enrollment(['student_id' => $student->id]);
        $registrar = $this->registrar();
        $this->actingAs($registrar);

        $this->record($enrollment, $one, $last, 'good')->assertJsonValidationErrors('result');
        // Another course, the term they enroll in now, and someone new.
        foreach ([[$enrollment, $math, $last], [$enrollment, $math, $this->term()], [$this->enrollment(), $one, $last]] as [$whose, $course, $term]) {
            $this->record($whose, $course, $term, 'passed')->assertJsonPath('errors.course_uuid.0', 'This student had no class of this course in that term.');
        }
        $this->record($enrollment, $one, $last, 'passed')->assertNoContent();
        $this->assertDatabaseHas('subject_results', ['student_id' => $student->id, 'course_id' => $one->id, 'term_id' => $last->id, 'result' => 'passed', 'recorded_by' => $registrar->id]);
        $this->record($enrollment, $one, $last, 'failed')->assertNoContent();
        $this->assertDatabaseCount('subject_results', 1);
        $this->record($enrollment, $one, $last, null)->assertNoContent();
        $this->assertDatabaseCount('subject_results', 0);
    }

    public function test_only_the_office_of_the_school_does_this(): void
    {
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        $one = $this->subject('Computer Programming 1');
        $class = $this->section($one, '1A');
        $enrollment = $this->enrollment();
        $urls = fn () => [
            $this->getJson($this->url($enrollment)), $this->check($enrollment, [$class]),
            $this->putJson($this->url($enrollment), ['academic_status' => 'regular', 'section' => '1A']), $this->record($enrollment, $one, $this->term(), null),
        ];

        foreach ($urls() as $response) {
            $response->assertUnauthorized();
        }
        $registrar = User::factory()->admin('school_registrar');
        foreach ([User::factory(), User::factory()->student(), User::factory()->teacher(), $registrar->inSchool($far), User::factory()->admin('school_admin')->inSchool($far)] as $someone) {
            $this->actingAs($someone->create());
            foreach ($urls() as $response) {
                $response->assertForbidden();
            }
        }
        foreach ([User::factory()->admin('school_admin'), $registrar->inSchools($far, UserFactory::school()), User::factory()->admin()] as $someone) {
            $this->actingAs($someone->create());
            $this->assertSame([200, 200, 200, 422], array_map(fn ($response) => $response->status(), $urls()));
        }
    }

    public function test_it_only_changes_while_the_enrollment_and_the_term_are_open(): void
    {
        $one = $this->subject('Computer Programming 1');
        $class = $this->section($one, '1A');
        $student = User::factory()->student('college', 1)->create();
        $last = $this->term('2025-2026', '2025-06-01', false);
        $this->section($one, '1A', term: $last, student: $student);
        $enrollment = $this->enrollment(['student_id' => $student->id]);
        $this->actingAs($this->registrar());
        $save = fn () => $this->putJson($this->url($enrollment), ['academic_status' => 'regular', 'section' => '1A']);

        foreach (['pending', 'approved', 'enrolled'] as $status) {
            $enrollment->update(['status' => $status]);
            $save()->assertStatus(409);
            $this->record($enrollment, $one, $last, 'passed')->assertStatus(409);
            $this->getJson($this->url($enrollment))->assertOk();
            $this->check($enrollment, [$class])->assertOk();
        }
        $enrollment->update(['status' => 'returned']);
        $save()->assertOk()->assertJsonPath('data.status', 'returned');

        $this->term()->update(['is_open' => false]);
        $save()->assertStatus(422)->assertJsonPath('message', '2026-2027 is closed. Choose an open term in the first step.');
        // How a closed term ended can always be recorded.
        $this->record($enrollment, $one, $last, 'passed')->assertNoContent();
    }

    public function test_it_is_checked_again_before_going_on(): void
    {
        [$one, $two, $math] = [$this->subject('Computer Programming 1'), $this->subject('Computer Programming 2'), $this->subject('Mathematics')];
        [$twoA, $mathA] = [$this->section($two, '1A'), $this->section($math, '1A')];
        $enrollment = $this->enrollment();
        $this->actingAs(User::factory()->admin()->create());
        $save = fn (CourseClass $math) => $this->putJson($this->url($enrollment), ['academic_status' => 'irregular', 'class_uuids' => [$twoA->uuid, $math->uuid]])->assertOk();
        $problem = function () use ($enrollment) {
            try {
                app(EnrollmentSubjectService::class)->requireFine($enrollment->fresh());
            } catch (ValidationException $problem) {
                return $problem->errors();
            }

            return null;
        };

        $this->assertSame(['subjects' => ['Choose the subjects.']], $problem());
        $save($mathA);
        $this->assertNull($problem());

        // Something that has to come first now.
        $two->prerequisites()->attach($one);
        $this->assertSame(['subjects' => ['Computer Programming 2 needs Computer Programming 1 first.']], $problem());
        $enrollment->refresh()->update(['override_reason' => 'The dean allows it.']);
        $this->assertNull($problem());

        $two->update(['is_active' => false]);
        $this->assertSame(['subjects' => ["Computer Programming 2 1A can't be chosen anymore. Choose the subjects again."]], $problem());
        $two->update(['is_active' => true]);

        // A class that is removed doesn't just disappear from it. Neither does a course.
        $gone = ['subjects' => ['A class that was chosen is gone. Choose the subjects again.']];
        $this->deleteJson("/api/classes/{$mathA->uuid}")->assertNoContent();
        $this->assertSame($gone, $problem());
        $mathA = $this->section($math, '1A');
        $two->prerequisites()->detach();
        $save($mathA);
        $this->assertNull($problem());
        $this->deleteJson("/api/courses/{$math->uuid}")->assertNoContent();
        $this->assertSame($gone, $problem());
    }

    private function subject(string $title, float $units = 3, bool $active = true): Course
    {
        $course = Course::create(['code' => fake()->unique()->bothify('S-####'), 'title' => $title, 'units' => $units, 'is_active' => $active]);
        $course->programs()->attach($this->bsit);

        return $course;
    }

    /** @param  array<array{0: int, 1: string, 2: string, 3?: string}>  $times  day, start, end and room */
    private function section(Course $course, string $code, array $times = [], ?School $school = null, ?Term $term = null, ?User $student = null): CourseClass
    {
        $class = $course->classes()->create(['code' => $code, 'school_id' => ($school ?? UserFactory::school())->id, 'term_id' => ($term ?? $this->term())->id]);
        foreach ($times as $time) {
            $class->schedules()->create(['day' => $time[0], 'starts_at' => $time[1], 'ends_at' => $time[2], 'room_id' => isset($time[3]) ? $this->room($time[3])->id : null]);
        }
        if ($student) {
            $class->students()->attach($student, ['course_id' => $course->id, 'term_id' => $class->term_id, 'enrolled_at' => now()]);
        }

        return $class;
    }

    private function room(string $name): Room
    {
        return Room::firstOrCreate(['school_id' => UserFactory::school()->id, 'name' => $name], ['rows_count' => 1, 'columns_count' => 2, 'chairs' => ['1-1', '1-2']]);
    }

    private function enrollment(array $data = []): TermEnrollment
    {
        return TermEnrollment::create([
            'student_type' => isset($data['student_id']) ? 'old' : 'new', 'term_id' => $this->term()->id, 'school_id' => UserFactory::school()->id, 'program_id' => $this->bsit->id, 'year_level' => 1, ...$data,
        ]);
    }

    private function credit(TermEnrollment $enrollment, Course $course): void
    {
        $enrollment->credits()->create(['course_id' => $course->id, 'title' => 'Something like it', 'grade' => '1.5', 'units' => 3]);
    }

    private function registrar(): User
    {
        return User::factory()->admin('school_registrar')->create();
    }

    private function url(TermEnrollment $enrollment, string $end = ''): string
    {
        return "/api/term-enrollments/{$enrollment->uuid}/subjects{$end}";
    }

    /** @param  array<CourseClass>  $classes */
    private function check(TermEnrollment $enrollment, array $classes)
    {
        return $this->postJson($this->url($enrollment, '/check'), ['class_uuids' => array_column($classes, 'uuid')]);
    }

    private function record(TermEnrollment $enrollment, Course $course, Term $term, ?string $result)
    {
        return $this->putJson("/api/term-enrollments/{$enrollment->uuid}/results", ['course_uuid' => $course->uuid, 'term_uuid' => $term->uuid, 'result' => $result]);
    }
}

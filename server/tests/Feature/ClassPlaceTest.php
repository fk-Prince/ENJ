<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseClass;
use App\Models\Program;
use App\Models\Room;
use App\Models\School;
use App\Models\TermEnrollment;
use App\Models\User;
use App\Repository\SeatRepository;
use App\Service\EnrollmentSubjectService;
use Database\Factories\UserFactory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** The maximum of a class. It only refuses students when every class of the course is full. */
class ClassPlaceTest extends TestCase
{
    private const FULL = 'Every class of Introduction to Computing is full. Add a class or raise a maximum first.';

    private Program $bsit;

    private Course $intro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bsit = $this->program();
        $this->intro = $this->subject('Introduction to Computing');
        $this->actingAs(User::factory()->admin('school_registrar')->create());
    }

    public function test_a_full_class_still_gets_students_while_another_has_places(): void
    {
        [$a, $b] = [$this->section('1A', 1, $this->students(1)), $this->section('1B', 2)];
        [$ana, $ben, $cy] = $this->students(3);

        $this->bulk([$ana], $a)->assertOk()->assertExactJson(['enrolled' => 1, 'moved' => 0]);
        $this->bulk([$ben, $cy], $a)->assertStatus(422)->assertJsonPath('errors', ['class_uuids' => ['Introduction to Computing has 1 place left, but you chose 2 students. Choose fewer students, add a class or raise a maximum.']]);
        $this->bulk([$ben], $a)->assertOk();
        $this->bulk([$cy], $b)->assertJsonPath('errors', ['class_uuids' => [self::FULL]]);
        $this->assertSame([3, 0], [$a->students()->count(), $b->students()->count()]);

        // The same on the page of one class.
        $enroll = fn (CourseClass $class, User ...$students) => $this->postJson("/api/classes/{$class->uuid}/students", ['student_uuids' => array_column($students, 'uuid')]);
        $enroll($b, $cy)->assertJsonPath('errors', ['student_uuids' => [self::FULL]]);
        $b->update(['max_students' => 3]);
        $enroll($b, $cy)->assertOk()->assertExactJson(['enrolled' => 1]);
        // Or without a maximum.
        $enroll($b, ...$this->students(2))->assertJsonPath('errors', ['student_uuids' => [self::FULL]]);
        $b->update(['max_students' => null]);
        $enroll($a, ...$this->students(2))->assertOk();
    }

    public function test_moving_and_staying_need_no_new_place(): void
    {
        [$ana, $ben] = $this->students(2);
        [$a, $b] = [$this->section('1A', 1, [$ana]), $this->section('1B', 1, [$ben])];

        $this->bulk([$ana, $ben], $b)->assertOk()->assertExactJson(['enrolled' => 0, 'moved' => 1]);
        $this->assertSame([0, 2], [$a->students()->count(), $b->students()->count()]);
        // Only the others need one.
        $b->update(['max_students' => 2]);
        $this->bulk([$ana, $ben, ...$this->students(2)], $a)->assertJsonPath('errors.class_uuids.0', 'Introduction to Computing has 1 place left, but 2 of the 4 students you chose need one. Choose fewer students, add a class or raise a maximum.');
        $this->bulk([$ana, $ben, ...$this->students(1)], $a)->assertOk()->assertExactJson(['enrolled' => 1, 'moved' => 2]);
    }

    public function test_only_classes_of_the_same_course_school_and_term_help(): void
    {
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        $a = $this->section('1A', 1, $this->students(1));
        $math = $this->section('1A', 1, course: $this->subject('Mathematics'));
        $this->section('1B', 9)->update(['school_id' => $far->id]);
        $this->section('1B', 9)->update(['term_id' => $this->term('Semester 2', '2026-11-01')->id]);

        // Nobody is in Mathematics either: all of it or nothing.
        $this->bulk($this->students(1), $math, $a)->assertJsonPath('errors', ['class_uuids' => [self::FULL]]);
        $this->assertSame(0, $math->students()->count());
        $this->bulk($this->students(2), $math, $a)->assertJsonCount(2, 'errors.class_uuids');
        $this->bulk($this->students(1), $math)->assertOk();
    }

    public function test_enrollments_on_their_way_keep_a_place(): void
    {
        $a = $this->section('1A', 1);
        $coming = $this->enrollment($a);
        [$ana] = $this->students(1);
        foreach (['pending', 'approved', 'paid', 'returned'] as $status) {
            $coming->update(['status' => $status]);
            $this->bulk([$ana], $a)->assertJsonPath('errors.class_uuids.0', self::FULL);
            $this->choices($this->enrollment())->assertJsonPath('data.classes.0.taken', 1)->assertJsonPath('data.classes.0.is_full', true)->assertJsonPath('data.courses.0.is_full', true);
            // Not in the way of itself.
            $this->choices($coming)->assertJsonPath('data.classes.0.taken', 0)->assertJsonPath('data.classes.0.is_full', false)->assertJsonPath('data.courses.0.is_full', false);
        }
        $coming->update(['status' => 'draft']);
        $this->choices($this->enrollment())->assertJsonPath('data.classes.0.taken', 0);

        // Someone who is in the class already is counted once, and their enrollment keeps the place for them.
        $coming->update(['status' => 'pending', 'student_id' => $ana->id]);
        $this->bulk([$ana], $a)->assertOk()->assertExactJson(['enrolled' => 1, 'moved' => 0]);
        $this->choices($this->enrollment())->assertJsonPath('data.classes.0.taken', 1);
        $b = $this->section('1B', 1);
        $coming->classes()->sync([$b->id]);
        $this->choices($this->enrollment())->assertJsonPath('data.classes.*.taken', [0, 1]);
        // Once it is done, only the class counts.
        $coming->update(['status' => 'enrolled']);
        $this->choices($this->enrollment())->assertJsonPath('data.classes.*.taken', [0, 1]);
    }

    public function test_what_has_places_comes_first(): void
    {
        $math = $this->subject('Mathematics');
        [$a, $b, $c] = [$this->section('1A', 2, $this->students(2)), $this->section('1B', 3, $this->students(1)), $this->section('1C')];
        [$mathA, $mathB] = [$this->section('1A', 5, course: $math), $this->section('1B', 1, course: $math)];
        $empty = $this->subject('Without A Class');

        $data = $this->choices($this->enrollment())->assertOk()->json('data');
        $this->assertSame([[$b->uuid, 1, 3, false], [$c->uuid, 0, null, false], [$a->uuid, 2, 2, true], [$mathA->uuid, 0, 5, false], [$mathB->uuid, 0, 1, false]],
            array_map(fn (array $class) => [$class['uuid'], $class['taken'], $class['max_students'], $class['is_full']], $data['classes']));
        // The fewest that are left in one of its classes.
        $this->assertSame([['1B', false, 1], ['1C', false, null], ['1A', true, 0]], array_map(fn (array $section) => [$section['code'], $section['is_full'], $section['places']], $data['sections']));
        $this->assertSame([false, false, false], array_column($data['courses'], 'is_full'));

        $c->update(['max_students' => 1]);
        $this->bulk($this->students(3), $c)->assertOk();
        $this->choices($this->enrollment())->assertJsonPath('data.courses.*.is_full', [true, false, false])->assertJsonPath('data.courses.2.uuid', $empty->uuid)
            ->assertJsonPath('data.classes.*.code', ['1B', '1A', '1C', '1A', '1B'])->assertJsonPath('data.sections.*.code', ['1B', '1A', '1C']);
    }

    public function test_choosing_subjects_is_refused_when_every_class_is_full(): void
    {
        [$ana] = $this->students(1);
        [$a, $b] = [$this->section('1A', 1, [$ana]), $this->section('1B', 1)];
        $enrollment = $this->enrollment();
        $regular = ['academic_status' => 'regular', 'section' => '1A'];
        $irregular = ['academic_status' => 'irregular', 'class_uuids' => [$b->uuid]];

        // 1A is full, but 1B has a place.
        $this->choose($enrollment, $regular)->assertOk()->assertJsonPath('data.classes.0.is_full', true)->assertJsonPath('data.classes.0.taken', 1)->assertJsonPath('data.classes.0.max_students', 1);
        $other = $this->enrollment($b, ['status' => 'pending']);
        $this->choose($enrollment, $regular)->assertJsonPath('errors', ['section' => [self::FULL]]);
        // A reason doesn't help.
        $this->choose($enrollment, [...$irregular, 'override_reason' => 'The dean allows it.'])->assertJsonPath('errors', ['class_uuids' => [self::FULL]]);

        // One that was returned has its place, also in another class of the course.
        $other->update(['status' => 'returned']);
        $this->choose($other, $regular)->assertOk()->assertJsonPath('data.classes.0.code', '1A');
        // And so has someone who is in a class already.
        $this->choose($this->enrollment(null, ['student_id' => $ana->id]), $irregular)->assertOk();
    }

    public function test_the_places_are_checked_when_it_is_submitted_but_not_later(): void
    {
        $a = $this->section('1A', 1);
        $enrollment = $this->enrollment($a, ['academic_status' => 'regular', 'section' => '1A']);
        $submit = fn () => $this->postJson("/api/term-enrollments/{$enrollment->uuid}/submit")->assertStatus(422);
        $submit()->assertJsonMissingPath('errors.subjects');
        // Someone else was faster.
        $this->bulk($this->students(1), $a)->assertOk();
        $submit()->assertJsonPath('errors.subjects', [self::FULL]);

        $service = app(EnrollmentSubjectService::class);
        // The checks at approve and enroll don't look at places.
        $service->requireFine($enrollment->refresh());
        $enrollment->update(['status' => 'returned']);
        $service->requirePlaces($enrollment);
        $enrollment->update(['status' => 'draft']);
        $this->expectException(ValidationException::class);
        $service->requirePlaces($enrollment);
    }

    public function test_an_enrolled_student_changes_to_another_class(): void
    {
        [$ana, $ben] = $this->students(2);
        $math = $this->subject('Mathematics');
        [$a, $b, $c, $d] = [$this->section('1A', 5, [$ana]), $this->section('1B', 1, [$ben]), $this->section('1C'), $this->section('1D')];
        $mathA = $this->section('1A', null, [$ana], $math);
        $room = Room::create(['school_id' => UserFactory::school()->id, 'name' => 'Room 1', 'rows_count' => 1, 'columns_count' => 1, 'chairs' => ['1-1']]);
        $this->meets($a, 2, '08:00', '09:00', $room);
        $this->meets($b, 3, '08:00', '09:00');
        $this->meets($c, 1, '08:00', '10:00');
        $this->meets($d, 4, '08:00', '09:00');
        $this->meets($mathA, 1, '09:00', '11:00');
        $overlap = 'Introduction to Computing 1C and Mathematics 1A overlap on Monday, 9:00-10:00 AM.';
        $enrollment = $this->enrollment($a, ['status' => 'enrolled', 'student_id' => $ana->id]);
        $enrollment->classes()->attach($mathA);
        app(SeatRepository::class)->replace($a, $room, [$ana->id => '1-1']);
        $url = fn (CourseClass $class) => "/api/term-enrollments/{$enrollment->uuid}/classes/{$class->uuid}";
        $change = fn (CourseClass $from, CourseClass $to) => $this->putJson($url($from), ['class_uuid' => $to->uuid]);

        // The full one comes last. The time of the class they leave is free then.
        $others = $this->getJson($url($a).'/others')->assertOk()->json('data');
        $this->assertSame([['1C', 0, false, $overlap], ['1D', 0, false, null], ['1B', 1, true, null]], array_map(fn (array $class) => [$class['code'], $class['taken'], $class['is_full'], $class['overlaps']], $others));
        $this->assertSame('Introduction to Computing', $others[0]['course']['title']);

        $this->putJson($url($a), [])->assertJsonPath('errors.class_uuid.0', 'Choose a class.');
        $far = $this->section('2A');
        $far->update(['school_id' => School::create(['name' => 'Far School', 'code' => 'FAR'])->id]);
        $later = $this->section('2B');
        $later->update(['term_id' => $this->term('Semester 2', '2026-11-01')->id]);
        foreach ([$a, $mathA, $far, $later] as $wrong) {
            $change($a, $wrong)->assertJsonPath('errors', ['class_uuid' => ['Choose another class of this course from the list.']]);
        }
        $change($a, $c)->assertStatus(422)->assertJsonPath('errors', ['class_uuid' => [$overlap]]);
        // Nothing of it was saved.
        $this->assertSame([$a->id, $mathA->id], $ana->classes()->orderBy('classes.id')->pluck('classes.id')->all());
        $this->assertDatabaseCount('class_seats', 1);
        $this->assertDatabaseCount('notifications', 0);

        // It is full, but the course isn't.
        $change($a, $b)->assertOk()->assertJsonPath('data.status', 'enrolled')->assertJsonPath('data.classes.*.uuid', [$b->uuid, $mathA->uuid]);
        $this->assertSame([$b->id, $mathA->id], $ana->classes()->orderBy('classes.id')->pluck('classes.id')->all());
        $this->assertDatabaseCount('class_seats', 0);
        $this->assertSame(['You are now in class 1B of Introduction to Computing'], $ana->notifications()->pluck('text')->all());
        // Someone else did it a moment ago.
        $change($a, $d)->assertStatus(409)->assertJsonPath('message', "This student isn't in that class anymore. Load the page again.");
        $this->getJson($url($a).'/others')->assertStatus(409);

        // One without a time gets a free one.
        $none = $this->section('1E');
        $change($b, $none)->assertOk()->assertJsonPath('data.classes.1.uuid', $none->uuid)->assertJsonPath('data.classes.1.schedules.0.room', 'Room 1');
        $this->assertSame(1, $none->schedules()->count());
    }

    public function test_who_changes_a_class_and_when(): void
    {
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        [$ana] = $this->students(1);
        [$a, $b] = [$this->section('1A', null, [$ana]), $this->section('1B')];
        $enrollment = $this->enrollment($a, ['status' => 'enrolled', 'student_id' => $ana->id]);
        $url = "/api/term-enrollments/{$enrollment->uuid}/classes/{$a->uuid}";
        $try = fn () => [$this->getJson("{$url}/others")->status(), $this->putJson($url, ['class_uuid' => $b->uuid])->status()];

        foreach ([User::factory()->teacher(), User::factory()->admin('school_cashier'), User::factory()->admin('school_registrar')->inSchool($far)] as $someone) {
            $this->actingAs($someone->create());
            $this->assertSame([403, 403], $try());
        }
        $this->actingAs($ana);
        $this->assertSame([403, 403], $try());

        $this->actingAs(User::factory()->admin('school_admin')->create());
        foreach (['draft', 'returned', 'paid'] as $status) {
            $enrollment->update(['status' => $status]);
            $this->assertSame([409, 409], $try());
        }
        $enrollment->update(['status' => 'enrolled']);
        $this->term()->update(['is_open' => false]);
        $this->putJson($url, ['class_uuid' => $b->uuid])->assertStatus(422)->assertJsonPath('message', "2026-2027 is closed, so its classes can't change anymore.");
        $this->term()->update(['is_open' => true]);
        $ana->student->update(['school_id' => $far->id]);
        $this->putJson($url, ['class_uuid' => $b->uuid])->assertJsonPath('errors.class_uuid.0', "{$ana->name} is at another school now. Change their classes there.");
        $ana->student->update(['school_id' => $enrollment->school_id]);
        $this->assertSame([200, 200], $try());
    }

    public function test_an_enrollment_that_is_done_follows_the_classes(): void
    {
        [$ana, $ben] = $this->students(2);
        $math = $this->subject('Mathematics');
        [$a, $b] = [$this->section('1A', null, [$ana, $ben]), $this->section('1B')];
        $mathA = $this->section('1A', null, [$ana], $math);
        $done = $this->enrollment($a, ['status' => 'enrolled', 'student_id' => $ana->id]);
        $done->classes()->attach($mathA);
        // What was chosen, and what was in another term, stays.
        $coming = $this->enrollment($a, ['status' => 'paid', 'student_id' => $ben->id]);
        $last = $this->section('1C');
        $last->update(['term_id' => $this->term('2025-2026', '2025-06-01', false)->id]);
        $before = $this->enrollment($last, ['status' => 'enrolled', 'student_id' => $ana->id, 'term_id' => $last->term_id]);
        $shown = fn (TermEnrollment $enrollment) => $this->getJson("/api/term-enrollments/{$enrollment->uuid}")->assertOk()->json('data.classes.*.uuid');

        $this->bulk([$ana, $ben], $b)->assertOk()->assertExactJson(['enrolled' => 0, 'moved' => 2]);
        $this->assertSame([[$b->uuid, $mathA->uuid], [$a->uuid], [$last->uuid]], [$shown($done), $shown($coming), $shown($before)]);
        $this->deleteJson("/api/classes/{$mathA->uuid}/students/{$ana->uuid}")->assertNoContent();
        $this->assertSame([$b->uuid], $shown($done));
        // Also a course that is new for them.
        $this->postJson("/api/classes/{$mathA->uuid}/students", ['student_uuids' => [$ana->uuid]])->assertOk();
        $this->assertSame([[$b->uuid, $mathA->uuid], [$last->uuid]], [$shown($done), $shown($before)]);
    }

    public function test_many_students_take_few_queries(): void
    {
        $classes = collect(range(1, 8))->map(fn (int $number) => $this->section('1A', 40, course: $this->subject("Subject {$number}")));
        $students = $this->students(40);
        DB::enableQueryLog();
        $this->bulk($students, ...$classes)->assertOk()->assertExactJson(['enrolled' => 320, 'moved' => 0]);
        $this->assertLessThan(50, count(DB::getQueryLog()));
        $this->bulk($this->students(1), ...$classes)->assertJsonCount(8, 'errors.class_uuids');
    }

    private function subject(string $title): Course
    {
        $course = Course::create(['code' => fake()->unique()->bothify('S-####'), 'title' => $title, 'units' => 1]);
        $course->programs()->attach($this->bsit);

        return $course;
    }

    /** @param  iterable<User>  $students */
    private function section(string $code, ?int $max = null, iterable $students = [], ?Course $course = null): CourseClass
    {
        $class = ($course ?? $this->intro)->classes()->create(['code' => $code, 'max_students' => $max, 'school_id' => UserFactory::school()->id, 'term_id' => $this->term()->id]);
        foreach ($students as $student) {
            $class->students()->attach($student, ['course_id' => $class->course_id, 'term_id' => $class->term_id, 'enrolled_at' => now()]);
        }

        return $class;
    }

    private function meets(CourseClass $class, int $day, string $from, string $to, ?Room $room = null): void
    {
        $class->schedules()->create(['day' => $day, 'starts_at' => $from, 'ends_at' => $to, 'room_id' => $room?->id]);
    }

    /** @return Collection<int, User> */
    private function students(int $count): Collection
    {
        return User::factory()->student('college', 1)->count($count)->create();
    }

    private function enrollment(?CourseClass $chosen = null, array $data = []): TermEnrollment
    {
        $enrollment = TermEnrollment::create([
            'student_type' => isset($data['student_id']) ? 'old' : 'new', 'term_id' => $this->term()->id, 'school_id' => UserFactory::school()->id, 'program_id' => $this->bsit->id, 'year_level' => 1, ...$data,
        ]);
        $enrollment->classes()->sync($chosen ? [$chosen->id] : []);

        return $enrollment;
    }

    /** @param  iterable<User>  $students */
    private function bulk(iterable $students, CourseClass ...$classes)
    {
        return $this->postJson('/api/enrollments', ['student_uuids' => collect($students)->pluck('uuid')->all(), 'class_uuids' => array_column($classes, 'uuid')]);
    }

    private function choices(TermEnrollment $enrollment)
    {
        return $this->getJson("/api/term-enrollments/{$enrollment->uuid}/subjects");
    }

    private function choose(TermEnrollment $enrollment, array $data)
    {
        return $this->putJson("/api/term-enrollments/{$enrollment->uuid}/subjects", $data);
    }
}

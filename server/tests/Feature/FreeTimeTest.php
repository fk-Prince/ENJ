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
use App\Service\ClassScheduleService;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The system chooses when and where a class meets, unless someone did. The office can change it later. */
class FreeTimeTest extends TestCase
{
    private Program $program;

    protected function setUp(): void
    {
        parent::setUp();
        $this->program = $this->program();
        UserFactory::school();
        $this->term();
        $this->actingAs(User::factory()->admin('school_registrar')->create());
    }

    public function test_a_free_time_is_found_in_the_week(): void
    {
        $course = $this->subject('Cooking');
        $this->assertNull($this->free($course));
        $small = $this->room('Small', 10);
        $big = $this->room('Big', 30);
        $this->room('Off', 90)->update(['is_active' => false]);
        $this->room('Elsewhere', 90, School::create($this->schoolData()));

        // Monday at seven. With a maximum in the smallest room that is big enough, without one in the biggest.
        $this->assertSame(['day' => 1, 'starts_at' => '07:00', 'ends_at' => '10:00', 'room' => 'Big', 'room_uuid' => $big->uuid], $this->free($course));
        $this->assertSame('Small', $this->free($course, ['max_students' => 10])['room']);
        $this->assertSame('Big', $this->free($course, ['max_students' => 11])['room']);
        $this->assertNull($this->free($course, ['max_students' => 31]));
        $this->assertDatabaseCount('classes', 0)->assertDatabaseCount('class_schedules', 0);

        // The room is used: the next one, then later. Half hours are fine, and right after each other too.
        $this->meets($this->subject('Math', 1.5), '2A', 1, '07:00', '08:30', $big);
        $this->assertSame([1, '07:00', 'Small'], $this->short($this->free($course)));
        $this->assertSame([1, '07:00', 'Small'], $this->short($this->free($course, ['max_students' => 5])));
        $this->assertSame([1, '08:30', 'Big'], $this->short($this->free($course, ['max_students' => 30])));
        $this->meets($this->subject('Math', 1.5), '2B', 1, '07:00', '08:30', $small);
        $this->assertSame([1, '08:30', 'Small'], $this->short($this->free($course, ['max_students' => 5])));
        // Other times in the form: spread over the week.
        $this->assertSame([2, '07:00', 'Big'], $this->short($this->free($course, ['schedules' => [['day' => 1, 'starts_at' => '13:00']]])));

        // It is over by nine in the evening, on Saturday too, and then there is nothing left.
        foreach (range(1, 6) as $day) {
            $this->meets($this->subject('Long', 9.5), '3A', $day, '08:30', '18:00', $big);
        }
        $this->assertSame([1, '18:00', 'Big'], $this->short($this->free($course, ['max_students' => 30])));
        $this->assertNull($this->free($this->subject('Longer', 3.5), ['max_students' => 30]));
        // Split over two days it does fit.
        $this->assertSame([2, '18:00', 'Big'], $this->short($this->free($this->subject('Longer', 3.5), ['max_students' => 30, 'schedules' => [['day' => 1, 'starts_at' => '18:00']]])));
        // Six times of 95 minutes don't fit in before half past eight, six times of 30 minutes do.
        $most = ['max_students' => 30, 'schedules' => array_map(fn (int $day) => ['day' => $day, 'starts_at' => '18:00'], range(1, 5))];
        $this->assertSame([6, '18:00', 'Big'], $this->short($this->free($this->subject('Longest', 9.5), $most)));
        $this->assertSame([6, '07:00', 'Big'], $this->short($this->free($course, $most)));
    }

    public function test_the_hours_are_split_over_the_given_times_and_one_more(): void
    {
        $room = $this->room('A', 30);
        $course = $this->subject('Cooking');
        $row = fn (int $day, string $start) => ['day' => $day, 'starts_at' => $start, 'room_uuid' => $room->uuid];
        $find = fn (Course $course, array ...$rows) => array_slice($this->free($course, ['schedules' => $rows]), 0, 3);
        $time = fn (int $day, string $start, string $end) => ['day' => $day, 'starts_at' => $start, 'ends_at' => $end];

        $this->assertSame($time(1, '07:00', '10:00'), $find($course));
        $this->assertSame($time(2, '07:00', '08:30'), $find($course, $row(1, '07:00')));
        $this->assertSame($time(3, '07:00', '08:00'), $find($course, $row(1, '07:00'), $row(2, '07:00')));
        $this->assertSame($time(1, '07:00', '08:40'), $find($this->subject('Baking', 5), $row(2, '07:00'), $row(3, '07:00')));

        // Only Monday is left. The given times are shorter too, so the new one fits right after or between them.
        foreach (range(2, 6) as $day) {
            $this->meets($this->subject('Long'), '3A', $day, '07:00', '21:00', $room);
        }
        $this->assertSame($time(1, '08:30', '10:00'), $find($course, $row(1, '07:00')));
        $this->assertSame($time(1, '08:00', '09:00'), $find($course, $row(1, '07:00'), $row(1, '09:00')));
        $this->assertSame($time(1, '11:00', '12:40'), $find($this->subject('Baking', 5), $row(1, '07:00'), $row(1, '09:00')));
        // What was found can be saved with the others.
        $this->actingAs(User::factory()->admin('school_admin')->create())->postJson("/api/courses/{$course->uuid}/classes", ['year' => 1, 'schedules' => [$row(1, '07:00'), $row(1, '09:00'), $row(1, '08:00')]])->assertCreated()->assertJsonPath('data.schedules.*.ends_at', ['08:00', '09:00', '10:00']);
    }

    public function test_the_teacher_the_section_and_the_students_are_free(): void
    {
        $rooms = [$this->room('A', 30), $this->room('B', 30), $this->room('C', 30)];
        [$teacher, $other] = User::factory()->teacher()->count(2)->create();
        $course = $this->subject('Cooking');
        $math = $this->meets($this->subject('Math'), '1A', 1, '07:00', '10:00', $rooms[0], $teacher);

        // The teacher is busy on Monday until ten. Another one can teach in the next room.
        $this->assertSame([1, '10:00', 'A'], $this->short($this->free($course, ['teacher_uuid' => $teacher->uuid])));
        $this->assertSame([1, '07:00', 'B'], $this->short($this->free($course, ['teacher_uuid' => $other->uuid])));

        // 1A has three hours on Monday, so its next class is on Tuesday. 1A of a program without a course in common is another section.
        $this->assertSame([2, '07:00', 'A'], $this->short($this->free($course, ['class_uuid' => $this->bare($course, '1A')->uuid])));
        $alone = Course::create(['code' => 'ALONE', 'title' => 'Alone']);
        $this->assertSame([1, '07:00', 'B'], $this->short($this->free($alone, ['class_uuid' => $this->bare($alone, '1A')->uuid])));

        // A student of the class is in Math then, and an enrollment on its way chose Math too. A draft doesn't count.
        $class = $this->bare($course, '1C');
        $find = fn () => $this->short($this->free($course, ['class_uuid' => $class->uuid]));
        $enrollment = $this->enrollment([$class, $math], 'draft');
        $this->assertSame([1, '07:00', 'B'], $find());
        $enrollment->update(['status' => 'approved']);
        $this->assertSame([1, '10:00', 'A'], $find());
        $enrollment->delete();
        $ana = User::factory()->student()->create();
        $class->students()->attach($ana->id, ['course_id' => $class->course_id, 'term_id' => $class->term_id, 'enrolled_at' => now()]);
        $this->assertSame([1, '07:00', 'B'], $find());
        $math->students()->attach($ana->id, ['course_id' => $math->course_id, 'term_id' => $math->term_id, 'enrolled_at' => now()]);
        $this->assertSame([1, '10:00', 'A'], $find());

        // In a term at another time of the year everything is free.
        $later = Term::create(['name' => 'Later', 'starts_on' => '2028-01-01', 'ends_on' => '2028-05-31']);
        $this->assertSame([1, '07:00', 'A'], $this->short($this->free($course, ['teacher_uuid' => $teacher->uuid, 'term_uuid' => $later->uuid, 'year' => 1])));
    }

    public function test_who_asks_for_a_free_time_and_with_what(): void
    {
        $this->room('A', 30);
        $far = School::create($this->schoolData());
        $course = $this->subject('Cooking');
        $url = "/api/courses/{$course->uuid}/free-time";
        $class = $this->bare($course, '1A');
        $elsewhere = $this->bare($course, '1A', $far);

        $this->postJson($url, ['class_uuid' => $elsewhere->uuid])->assertForbidden();
        $this->postJson("/api/courses/{$this->subject('Math')->uuid}/free-time", ['class_uuid' => $class->uuid])->assertNotFound();
        $this->postJson($url, ['schedules' => [['day' => 7, 'starts_at' => 'x']], 'max_students' => 0, 'year' => 6])->assertOnlyJsonValidationErrors(['schedules.0.day', 'schedules.0.starts_at', 'max_students', 'year']);
        $this->postJson($url, ['teacher_uuid' => fake()->uuid()])->assertOnlyJsonValidationErrors('teacher_uuid');
        // Its own times are only in the way while they are in the form.
        $class->schedules()->create(['day' => 1, 'starts_at' => '07:00', 'ends_at' => '10:00']);
        $free = fn (array $data = []) => array_slice($this->free($course, ['class_uuid' => $class->uuid, ...$data]), 0, 3);
        $this->assertSame(['day' => 2, 'starts_at' => '07:00', 'ends_at' => '08:30'], $free());
        $this->assertSame(['day' => 1, 'starts_at' => '07:00', 'ends_at' => '10:00'], $free(['schedules' => []]));
        $this->term()->update(['is_open' => false]);
        $this->postJson($url, ['class_uuid' => $class->uuid])->assertStatus(422);
        $this->postJson($url)->assertOnlyJsonValidationErrors('term_uuid');

        foreach ([User::factory()->student(), User::factory()->teacher(), User::factory()->admin('school_cashier')] as $person) {
            $this->actingAs($person->create())->postJson($url)->assertForbidden();
            $this->putJson("/api/classes/{$class->uuid}/schedule", ['schedules' => []])->assertForbidden();
        }
    }

    public function test_a_new_class_without_times_gets_one(): void
    {
        $room = $this->room('A', 30);
        $course = $this->subject('Cooking');
        $this->actingAs(User::factory()->admin('school_admin')->create());
        $add = fn (array $more = []) => $this->postJson("/api/courses/{$course->uuid}/classes", ['year' => 1, ...$more])->assertCreated();
        $time = fn (int $day, string $start, string $end) => ['day' => $day, 'starts_at' => $start, 'ends_at' => $end, 'room' => 'A', 'room_uuid' => $room->uuid];

        $uuid = $add()->assertJsonPath('data.schedules', [$time(1, '07:00', '10:00')])->assertJsonPath('data.max_students', 30)->json('data.uuid');
        $add(['schedules' => [], 'max_students' => 20])->assertJsonPath('data.schedules', [$time(1, '10:00', '13:00')])->assertJsonPath('data.max_students', 20);
        // What was entered stays, also without a room.
        $add(['schedules' => [['day' => 3, 'starts_at' => '08:00']]])->assertJsonCount(1, 'data.schedules')->assertJsonPath('data.schedules.0.room', null);
        // Nothing is big enough, so it has no time yet.
        $add(['max_students' => 31])->assertJsonPath('data.schedules', [])->assertJsonPath('data.max_students', 31);
        // Somebody takes the time away: it stays away until a student comes.
        $this->putJson("/api/classes/{$uuid}", ['schedules' => []])->assertOk()->assertJsonPath('data.schedules', []);
        $this->putJson("/api/classes/{$uuid}", ['max_students' => 25])->assertOk()->assertJsonPath('data.schedules', []);
        $ana = User::factory()->student()->create();
        $this->postJson("/api/classes/{$uuid}/students", ['student_uuids' => [$ana->uuid]])->assertOk();
        $this->assertSame([[1, '07:00', 'A']], $this->times($uuid));
    }

    public function test_everyone_who_enrolls_in_bulk_can_come(): void
    {
        $this->room('Small', 2);
        $rooms = [$this->room('A', 5), $this->room('B', 5)];
        [$cooking, $math, $english] = [$this->bare($this->subject('Cooking'), '1A'), $this->bare($this->subject('Math'), '1B'), $this->subject('English')];
        [$ana, $ben, $cara] = User::factory()->student()->count(3)->create();
        // Ana has English on Monday morning.
        $has = $this->meets($english, '2A', 1, '07:00', '10:00', $rooms[0]);
        $has->students()->attach($ana->id, ['course_id' => $has->course_id, 'term_id' => $has->term_id, 'enrolled_at' => now()]);

        $this->postJson('/api/enrollments', ['student_uuids' => [$ana->uuid, $ben->uuid, $cara->uuid], 'class_uuids' => [$cooking->uuid, $math->uuid]])->assertOk()->assertJsonPath('enrolled', 6);
        // Two classes of different sections, but the same students, so not at the same time. The small room has too few chairs.
        $this->assertSame([[1, '10:00', 'A']], $this->times($cooking->uuid));
        $this->assertSame([[1, '13:00', 'A']], $this->times($math->uuid));
        $this->assertSame(5, $cooking->fresh()->max_students);

        // More students than any room has chairs: they are enrolled, only without a time.
        $history = $this->bare($this->subject('History'), '1A');
        $many = User::factory()->student()->count(6)->create();
        $this->postJson("/api/classes/{$history->uuid}/students", ['student_uuids' => $many->pluck('uuid')->all()])->assertOk()->assertJsonPath('enrolled', 6);
        $this->assertSame([], $this->times($history->uuid));
        $this->assertNull($history->fresh()->max_students);
        // Who isn't let in leaves nothing behind.
        $full = $this->bare($this->subject('Art'), '1A');
        $full->update(['max_students' => 2]);
        $this->postJson("/api/classes/{$full->uuid}/students", ['student_uuids' => $many->pluck('uuid')->all()])->assertStatus(422);
        $this->assertSame([], $this->times($full->uuid));
    }

    public function test_step_four_and_the_last_step_choose_a_time(): void
    {
        $this->room('A', 30);
        [$cooking, $math] = [$this->bare($this->subject('Cooking'), '1A'), $this->bare($this->subject('Math'), '1B')];
        $enrollment = $this->enrollment([], 'draft');
        $this->putJson("/api/term-enrollments/{$enrollment->uuid}/subjects", ['academic_status' => 'irregular', 'class_uuids' => [$cooking->uuid, $math->uuid]])->assertOk()
            ->assertJsonPath('data.classes.0.schedules.0.starts_at', '07:00')->assertJsonPath('data.classes.0.schedules.0.room', 'A')->assertJsonPath('data.classes.1.schedules.0.starts_at', '10:00');

        // Somebody took a time away before the student is enrolled.
        $math->schedules()->delete();
        $enrollment->update(['status' => 'paid', 'paid_at' => now()]);
        $this->postJson("/api/term-enrollments/{$enrollment->uuid}/enroll", ['email' => 'ana@enj.example'])->assertOk()->assertJsonPath('data.status', 'enrolled');
        $this->assertSame([[1, '10:00', 'A']], $this->times($math->uuid));
        $this->assertSame(1, $math->students()->count());
    }

    public function test_many_classes_take_as_many_queries_as_one(): void
    {
        foreach (range(1, 3) as $number) {
            $this->room("Room {$number}", 30 + $number);
        }
        $teacher = User::factory()->teacher()->create();
        $students = User::factory()->student()->count(20)->create()->pluck('id');
        $queries = function (int $count) use ($teacher, $students) {
            $classes = collect(range(1, $count))->map(fn (int $number) => $this->bare($this->subject("Course {$number}"), '1A'));
            $classes->each->update(['teacher_id' => $teacher->id]);
            DB::flushQueryLog();
            DB::enableQueryLog();
            app(ClassScheduleService::class)->chooseMissing($classes, $students);
            $total = count(DB::getQueryLog());
            DB::disableQueryLog();

            return [$total, $classes->map(fn (CourseClass $class) => $this->times($class->uuid)[0])];
        };
        [$one] = $queries(1);
        [$many, $times] = $queries(8);
        // One more, for the class that was in the week already.
        $this->assertLessThanOrEqual($one + 1, $many);
        // One teacher and one section, spread over the week.
        $this->assertSame([[2, '07:00'], [3, '07:00'], [4, '07:00'], [5, '07:00'], [6, '07:00'], [1, '10:00'], [2, '10:00'], [3, '10:00']], $times->map(fn (array $time) => [$time[0], $time[1]])->all());
    }

    public function test_registrars_only_change_the_schedule(): void
    {
        [$room, $small] = [$this->room('A', 30), $this->room('Small', 5)];
        $course = $this->subject('Cooking');
        $class = $this->bare($course, '1A');
        $class->update(['max_students' => 20]);
        $this->meets($this->subject('Math'), '2A', 2, '08:00', '11:00', $room);
        $save = fn (mixed $schedules) => $this->putJson("/api/classes/{$class->uuid}/schedule", ['schedules' => $schedules, 'max_students' => 7, 'teacher_uuid' => null]);

        $save([['day' => 1, 'starts_at' => '08:00', 'room_uuid' => $room->uuid]])->assertOk()->assertJsonPath('data.schedules.0.ends_at', '11:00')->assertJsonPath('data.max_students', 20)->assertJsonPath('data.uuid', $class->uuid);
        $save([['day' => 2, 'starts_at' => '10:00', 'room_uuid' => $room->uuid]])->assertJsonPath('errors', ['schedules.0.room_uuid' => ['A is used by Math 2A on Tuesday, 8:00-11:00 AM. Choose another room or time.']]);
        $save([['day' => 1, 'starts_at' => '08:00', 'room_uuid' => $small->uuid]])->assertOnlyJsonValidationErrors('max_students');
        $save([['day' => 7, 'starts_at' => '08:00']])->assertOnlyJsonValidationErrors('schedules.0.day');
        $this->putJson("/api/classes/{$class->uuid}/schedule")->assertOnlyJsonValidationErrors('schedules');
        $save([])->assertOk()->assertJsonPath('data.schedules', []);
        $this->putJson("/api/classes/{$class->uuid}", ['schedules' => []])->assertForbidden();

        $far = $this->bare($course, '1A', School::create($this->schoolData()));
        $this->putJson("/api/classes/{$far->uuid}/schedule", ['schedules' => []])->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->putJson("/api/classes/{$far->uuid}/schedule", ['schedules' => []])->assertOk();
        $this->term()->update(['is_open' => false]);
        $save([])->assertStatus(422);
    }

    private function free(Course $course, array $data = []): ?array
    {
        return $this->postJson("/api/courses/{$course->uuid}/free-time", $data)->assertOk()->json('data');
    }

    /** @return array{int, string, ?string}|null */
    private function short(?array $time): ?array
    {
        return $time ? [$time['day'], $time['starts_at'], $time['room']] : null;
    }

    private function times(string $class): array
    {
        return CourseClass::firstWhere('uuid', $class)->schedules->map(fn ($time) => $this->short($time->time()))->all();
    }

    private function room(string $name, int $chairs, ?School $school = null): Room
    {
        $places = array_map(fn (int $number) => intdiv($number, 10) + 1 .'-'.($number % 10 + 1), range(0, $chairs - 1));

        return Room::create(['school_id' => ($school ?? UserFactory::school())->id, 'name' => $name, 'rows_count' => 10, 'columns_count' => 10, 'chairs' => $places]);
    }

    private function subject(string $title, float $units = 3): Course
    {
        $course = Course::create(['code' => fake()->unique()->bothify('F-####'), 'title' => $title, 'units' => $units]);
        $course->programs()->attach($this->program);

        return $course;
    }

    /** A class without times, as if it was added before there were rooms. */
    private function bare(Course $course, string $code, ?School $school = null): CourseClass
    {
        return $course->classes()->create(['code' => $code, 'term_id' => $this->term()->id, 'school_id' => ($school ?? UserFactory::school())->id]);
    }

    private function meets(Course $course, string $code, int $day, string $start, string $end, Room $room, ?User $teacher = null): CourseClass
    {
        $class = $this->bare($course, $code);
        $class->update(['teacher_id' => $teacher?->id]);
        $class->schedules()->create(['day' => $day, 'starts_at' => $start, 'ends_at' => $end, 'room_id' => $room->id]);

        return $class;
    }

    /** @param  array<CourseClass>  $classes */
    private function enrollment(array $classes, string $status): TermEnrollment
    {
        $enrollment = TermEnrollment::create([
            'term_id' => $this->term()->id, 'school_id' => UserFactory::school()->id, 'program_id' => $this->program->id, 'student_type' => 'new', 'year_level' => 1, 'status' => $status, 'step' => 4,
            'info' => ['first_name' => 'Ana', 'middle_name' => null, 'last_name' => 'Cruz', 'suffix' => null, 'birth_date' => '2005-01-01', 'sex' => 'female', 'address' => null, 'phone' => '09171234567', 'email' => null, 'lrn' => null, 'guardian_name' => null, 'guardian_relationship' => null, 'guardian_phone' => null],
        ]);
        $enrollment->classes()->attach(array_column($classes, 'id'));

        return $enrollment;
    }
}

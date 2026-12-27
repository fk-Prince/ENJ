<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseClass;
use App\Models\Room;
use App\Models\School;
use App\Models\Term;
use App\Models\User;
use App\Repository\SeatRepository;
use Database\Factories\UserFactory;
use Database\Seeders\BsitSeeder;
use Database\Seeders\EnrollmentSampleSeeder;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Rooms with their chairs, when classes use them, and how many students fit. */
class RoomTest extends TestCase
{
    public function test_who_sees_and_changes_rooms(): void
    {
        $other = School::create($this->schoolData());
        $here = $this->room('Room 10');
        $this->room('room 9');
        $there = $this->room('Room 1', 1, $other);
        $new = ['name' => 'Lab', 'floor' => 2, 'rows_count' => 1, 'columns_count' => 1, 'chairs' => ['1-1']];

        foreach ([User::factory()->student(), User::factory()->teacher(), User::factory()->admin('school_cashier'), User::factory()] as $person) {
            $this->actingAs($person->create())->getJson('/api/rooms')->assertForbidden();
            $this->getJson("/api/rooms/{$here->uuid}")->assertForbidden();
            $this->postJson('/api/rooms', $new)->assertForbidden();
            $this->putJson("/api/rooms/{$here->uuid}", ['name' => 'X'])->assertForbidden();
        }

        // Registrars only look, and only at their own school.
        $this->actingAs(User::factory()->admin('school_registrar')->create());
        $this->assertSame(['room 9', 'Room 10'], $this->getJson('/api/rooms')->assertOk()->json('data.*.name'));
        $this->getJson("/api/rooms?school={$other->uuid}")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/rooms/{$here->uuid}")->assertOk()->assertExactJson(['data' => [
            'uuid' => $here->uuid, 'name' => 'Room 10', 'floor' => null, 'rows_count' => 1, 'columns_count' => 2, 'chairs' => ['1-1', '1-2'], 'is_active' => true,
            'school' => UserFactory::school()->only(['uuid', 'name', 'code']), 'times' => [],
        ]]);
        $this->getJson("/api/rooms/{$there->uuid}")->assertForbidden();
        $this->postJson('/api/rooms', $new)->assertForbidden();
        $this->putJson("/api/rooms/{$here->uuid}", ['name' => 'X'])->assertForbidden();

        // An admin of one school gets their own, whatever they send.
        $this->actingAs(User::factory()->admin('school_admin')->create());
        $lab = $this->postJson('/api/rooms', [...$new, 'school_uuid' => $other->uuid])->assertCreated()->assertJsonPath('data.school.code', 'ENJ')->assertJsonPath('data.times', [])->json('data.uuid');
        $this->putJson("/api/rooms/{$lab}", ['name' => 'Lab 1', 'school_uuid' => $other->uuid])->assertOk()->assertJsonPath('data.name', 'Lab 1')->assertJsonPath('data.school.code', 'ENJ')->assertJsonPath('data.floor', 2);
        $this->getJson("/api/rooms/{$there->uuid}")->assertForbidden();
        $this->putJson("/api/rooms/{$there->uuid}", ['name' => 'X'])->assertForbidden();
        $this->deleteJson("/api/rooms/{$lab}")->assertStatus(405);

        // Who works at two chooses one of them.
        $this->actingAs(User::factory()->admin('school_admin')->inSchools(UserFactory::school(), $other)->create());
        $this->postJson('/api/rooms', $new)->assertJsonPath('errors', ['school_uuid' => ['Choose a school.']]);
        $this->postJson('/api/rooms', [...$new, 'school_uuid' => $other->uuid])->assertCreated()->assertJsonPath('data.school.uuid', $other->uuid);

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/rooms', $new)->assertJsonPath('errors', ['school_uuid' => ['Choose a school.']]);
        // By school, and inactive ones too.
        $there->update(['is_active' => false]);
        $this->assertSame(['Lab 1', 'room 9', 'Room 10', 'Lab', 'Room 1'], $this->getJson('/api/rooms')->json('data.*.name'));
        $this->assertSame(['Lab', 'Room 1'], $this->getJson("/api/rooms?school={$other->uuid}")->json('data.*.name'));
        $this->getJson('/api/rooms?school=x')->assertJsonValidationErrors('school');
    }

    public function test_the_floor_is_one_of_the_school(): void
    {
        $school = UserFactory::school();
        $this->actingAs(User::factory()->admin('school_admin')->create());
        $add = fn (string $name, ?int $floor) => $this->postJson('/api/rooms', ['name' => $name, 'floor' => $floor, 'rows_count' => 1, 'columns_count' => 1, 'chairs' => ['1-1']]);
        $high = $add('High', 9)->assertCreated()->json('data.uuid');

        $school->update(['floors_count' => 2]);
        $add('Lab', 3)->assertJsonPath('errors', ['floor' => ['This school has 2 floors. Enter up to 2, or 0 for the ground floor.']]);
        foreach ([null, 0, 2] as $floor) {
            $add("Lab {$floor}.", $floor)->assertCreated()->assertJsonPath('data.floor', $floor);
        }
        // What was there before can stay.
        $this->putJson("/api/rooms/{$high}", ['name' => 'Higher', 'floor' => 9])->assertOk();
        $this->putJson("/api/rooms/{$high}", ['floor' => 8])->assertOnlyJsonValidationErrors('floor');
        $this->putJson("/api/rooms/{$high}", ['floor' => 1])->assertOk()->assertJsonPath('data.floor', 1);
    }

    public function test_rooms_have_a_name_and_chairs(): void
    {
        $this->actingAs(User::factory()->admin('school_admin')->create());
        $data = ['name' => 'Room 1', 'rows_count' => 2, 'columns_count' => 12, 'chairs' => ['2-1', '1-10', '1-2']];
        $add = fn (array $more) => $this->postJson('/api/rooms', [...$data, ...$more]);

        $this->postJson('/api/rooms')->assertOnlyJsonValidationErrors(['name', 'rows_count', 'columns_count', 'chairs']);
        foreach ([
            ['name', ''], ['name', str_repeat('x', 51)], ['floor', -1], ['floor', 201], ['floor', 1.5], ['rows_count', 0], ['rows_count', 21], ['columns_count', 0], ['columns_count', 21], ['columns_count', null],
            ['chairs', []], ['chairs', '1-1'], ['chairs', ['a' => '1-1']], ['chairs', ['3-1']], ['chairs', ['1-13']],
        ] as [$field, $wrong]) {
            $add([$field => $wrong])->assertOnlyJsonValidationErrors($field);
        }
        foreach (['0-1', '1-0', '01-1', '1', '1-1-1', "1-1\n1", 'a-b', 11, null] as $chair) {
            $add(['chairs' => ['1-1', $chair]])->assertOnlyJsonValidationErrors('chairs.1');
        }
        $add(['chairs' => ['1-1', '1-1']])->assertJsonValidationErrors('chairs.0');
        $add(['chairs' => []])->assertJsonPath('errors.chairs.0', 'Keep at least one chair.');
        $this->assertDatabaseCount('rooms', 0);

        // From the front to the back, and from left to right.
        $uuid = $add([])->assertCreated()->assertJsonPath('data.chairs', ['1-2', '1-10', '2-1'])->assertJsonPath('data.floor', null)->assertJsonPath('data.is_active', true)->json('data.uuid');
        $add(['name' => ' rOOM 1 '])->assertJsonPath('errors', ['name' => ['This school already has a room with this name. Choose another name.']]);
        $two = $add(['name' => 'Room 2'])->assertCreated()->json('data.uuid');
        $this->putJson("/api/rooms/{$two}", ['name' => 'ROOM 1'])->assertOnlyJsonValidationErrors('name');
        // Another school can have the same name.
        $this->room('Room 1', 1, School::create($this->schoolData()));

        $save = fn (array $data) => $this->putJson("/api/rooms/{$uuid}", $data);
        $save(['name' => 'ROOM 1', 'floor' => 3])->assertOk()->assertJsonPath('data.name', 'ROOM 1')->assertJsonPath('data.floor', 3)->assertJsonCount(3, 'data.chairs');
        $save(['floor' => null])->assertOk()->assertJsonPath('data.floor', null);
        // The chairs that stay have to fit.
        $save(['rows_count' => 1])->assertJsonPath('errors', ['chairs' => ['Some chairs are outside the room. Add rows or columns, or remove those chairs.']]);
        $save(['chairs' => ['3-1']])->assertOnlyJsonValidationErrors('chairs');
        $save(['chairs' => []])->assertOnlyJsonValidationErrors('chairs');
        $save(['is_active' => null])->assertOnlyJsonValidationErrors('is_active');
        $save(['rows_count' => 1, 'columns_count' => 2, 'chairs' => ['1-2', '1-1']])->assertOk()->assertJsonPath('data.chairs', ['1-1', '1-2'])->assertJsonPath('data.rows_count', 1);
        $save(['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $save(['is_active' => true])->assertOk()->assertJsonPath('data.is_active', true);
    }

    public function test_a_room_is_used_by_one_class_at_a_time(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        [$room, $next] = [$this->room('Room 101', 30), $this->room('Room 102', 30)];
        [$computing, $cooking] = [$this->subject('Introduction to Computing'), $this->subject('Cooking')];
        $one = $this->add($computing, [$this->time(1, '08:00', $room)])->assertCreated()->json('data.uuid');

        $refused = ['schedules.1.room_uuid' => ['Room 101 is used by Introduction to Computing 1A on Monday, 8:00-11:00 AM. Choose another room or time.']];
        foreach (['08:00', '06:31', '10:59'] as $start) {
            $this->add($cooking, [$this->time(1, '14:00'), $this->time(1, $start, $room)])->assertStatus(422)->assertJsonPath('errors', $refused);
        }
        // Right before, right after, on another day, in another room, or without a room.
        $two = $this->add($cooking, [$this->time(1, '07:15', $room), $this->time(1, '11:00', $room), $this->time(2, '08:00', $room), $this->time(1, '08:00', $next)])->assertCreated()->json('data.uuid');
        $this->add($cooking, [$this->time(1, '08:00')])->assertCreated();

        // Its own old times are not in the way.
        $this->putJson("/api/classes/{$one}", ['schedules' => [$this->time(1, '08:00', $room), $this->time(3, '08:00', $room)]])->assertOk();
        $this->putJson("/api/classes/{$one}", ['schedules' => [$this->time(1, '08:30', $room)]])
            ->assertJsonPath('errors', ['schedules.0.room_uuid' => ['Room 101 is used by Cooking 1A on Monday, 11:00-11:45 AM. Choose another room or time.']]);

        // The room shows them, in the order of the week.
        $times = $this->getJson("/api/rooms/{$room->uuid}")->assertOk()->json('data.times');
        $this->assertSame([[1, '07:15'], [1, '08:00'], [1, '11:00'], [2, '08:00'], [3, '08:00']], array_map(fn (array $time) => [$time['day'], $time['starts_at']], $times));
        $this->assertSame([
            'day' => 1, 'starts_at' => '08:00', 'ends_at' => '09:30', 'class' => ['uuid' => $one, 'code' => '1A'],
            'course' => ['uuid' => $computing->uuid, 'code' => $computing->code, 'title' => 'Introduction to Computing'], 'teacher' => null,
        ], $times[1]);
        // A class that is gone leaves its room free.
        $this->deleteJson("/api/classes/{$two}")->assertNoContent();
        $this->putJson("/api/classes/{$one}", ['schedules' => [$this->time(1, '08:30', $room)]])->assertOk();
    }

    public function test_terms_at_the_same_time_share_the_rooms(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $room = $this->room('Room 101', 30);
        $course = $this->subject('Cooking');
        $term = fn (string $name, string $from, string $to) => Term::create(['name' => $name, 'starts_on' => $from, 'ends_on' => $to]);
        $year = $term('Year', '2026-06-01', '2027-05-31');
        $second = $term('Second semester', '2027-01-10', '2027-05-31');
        // It starts on the last day of the year, so they have one day in common.
        $touching = $term('Summer', '2027-05-31', '2027-07-31');
        $later = $term('Next year', '2027-08-01', '2028-05-31');
        $time = [$this->time(1, '08:00', $room)];

        $first = $this->add($course, $time, ['term_uuid' => $year->uuid])->assertCreated()->json('data.uuid');
        foreach ([$second, $touching] as $same) {
            $this->add($course, $time, ['term_uuid' => $same->uuid])->assertOnlyJsonValidationErrors('schedules.0.room_uuid');
            $this->getJson("/api/rooms/{$room->uuid}?term={$same->uuid}")->assertJsonPath('data.times.0.class.uuid', $first);
        }
        $this->getJson("/api/rooms?term={$later->uuid}")->assertJsonCount(1, 'data')->assertJsonCount(0, 'data.0.times');
        $other = $this->add($course, $time, ['term_uuid' => $later->uuid])->assertCreated()->json('data.uuid');
        $this->getJson("/api/rooms?term={$later->uuid}")->assertJsonCount(1, 'data.0.times')->assertJsonPath('data.0.times.0.class.uuid', $other);

        // Other dates of a term look at the rooms too.
        $this->putJson("/api/terms/{$later->uuid}", ['starts_on' => '2027-05-01'])->assertOnlyJsonValidationErrors('starts_on');
        $this->assertSame('2027-08-01', $later->fresh()->starts_on->toDateString());
        $this->putJson("/api/terms/{$later->uuid}", ['starts_on' => '2027-07-01'])->assertOk();

        // Moving a class to another term looks at the rooms again, also when its times aren't sent.
        $this->putJson("/api/classes/{$other}", ['term_uuid' => $second->uuid])->assertOnlyJsonValidationErrors('schedules.0.room_uuid');
        $this->assertSame($later->id, CourseClass::firstWhere('uuid', $other)->term_id);
        $this->putJson("/api/classes/{$other}", ['term_uuid' => $second->uuid, 'schedules' => [$this->time(1, '11:00', $room)]])->assertOk()->assertJsonPath('data.term.uuid', $second->uuid);
    }

    public function test_a_room_is_of_the_school_and_active(): void
    {
        $other = School::create($this->schoolData());
        [$here, $there, $old] = [$this->room('Room 1'), $this->room('Room 1', 5, $other), $this->room('Old')];
        $course = $this->subject('Cooking');
        $this->actingAs(User::factory()->admin()->create());
        $school = ['school_uuid' => UserFactory::school()->uuid];
        $wrong = ['schedules.0.room_uuid' => ['Choose a room of this school.']];

        $uuid = $this->add($course, [$this->time(1, '08:00', $old)], $school)->assertCreated()->json('data.uuid');
        $old->update(['is_active' => false]);
        foreach ([$there->uuid, $old->uuid, fake()->uuid(), 'x'] as $room) {
            $this->add($course, [[...$this->time(2, '08:00'), 'room_uuid' => $room]], $school)->assertStatus(422)->assertJsonPath('errors', $wrong);
        }
        // Who uses it already can stay in it, and change the time.
        $this->putJson("/api/classes/{$uuid}", ['schedules' => [$this->time(1, '09:00', $old)]])->assertOk()->assertJsonPath('data.schedules.0.room', 'Old');
        // In another school it needs a room of that one. The maximum of the old room stays.
        $this->putJson("/api/classes/{$uuid}", ['school_uuid' => $other->uuid])->assertJsonPath('errors', $wrong);
        $this->putJson("/api/classes/{$uuid}", ['school_uuid' => $other->uuid, 'schedules' => [[...$this->time(1, '09:00'), 'room_uuid' => strtoupper($there->uuid)]]])
            ->assertOk()->assertJsonPath('data.school.uuid', $other->uuid)->assertJsonPath('data.schedules.0.room_uuid', $there->uuid)->assertJsonPath('data.max_students', 2);
        $this->assertSame([$there->id], CourseClass::firstWhere('uuid', $uuid)->schedules->pluck('room_id')->all());
        $this->assertTrue($here->is_active);
    }

    public function test_a_class_takes_the_units_of_its_course_in_hours(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach ([[3, '08:00', '11:00'], [1.5, '08:00', '09:30'], [0.5, '08:45', '09:15'], [9.5, '08:00', '17:30'], [3, '20:59', '23:59']] as [$units, $start, $end]) {
            $this->add($this->subject('Cooking', $units), [$this->time(6, $start)])->assertCreated()->assertJsonPath('data.schedules.0.ends_at', $end);
        }
        foreach ([[3, '21:00', '3 hours'], [3, '23:00', '3 hours'], [1.5, '22:30', '1 hour 30 minutes'], [1, '23:30', '1 hour'], [0.5, '23:30', '30 minutes']] as [$units, $start, $long]) {
            $this->add($this->subject('Cooking', $units), [$this->time(6, $start)])->assertStatus(422)
                ->assertJsonPath('errors', ['schedules.0.starts_at' => ["{$long} from here ends after midnight. Choose an earlier start."]]);
        }
        $this->getJson('/api/classes')->assertJsonPath('data.0.course.units', 3);
    }

    public function test_the_hours_are_split_over_the_week(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach ([
            [3, [[1, '08:00']], ['11:00']],
            [3, [[1, '08:00'], [3, '13:00']], ['09:30', '14:30']],
            [3, [[1, '08:00'], [3, '08:00'], [5, '08:00']], ['09:00', '09:00', '09:00']],
            // Twice on one day, also right after each other.
            [3, [[1, '08:00'], [1, '09:30']], ['09:30', '11:00']],
            // Whole minutes: 100 each, and 21.43 each.
            [5, [[1, '08:00'], [3, '08:00'], [5, '22:19']], ['09:40', '09:40', '23:59']],
            [2.5, array_map(fn (int $hour) => [1, "{$hour}:00"], range(10, 16)), array_map(fn (int $hour) => "{$hour}:21", range(10, 16))],
        ] as [$units, $times, $ends]) {
            $this->add($this->subject('Cooking', $units), array_map(fn (array $time) => $this->time(...$time), $times))->assertCreated()->assertJsonPath('data.schedules.*.ends_at', $ends);
        }
        // The message names the length of one time.
        foreach ([[3, 2, '22:30', '1 hour 30 minutes'], [3, 3, '23:00', '1 hour'], [5, 3, '22:20', '1 hour 40 minutes'], [1, 2, '23:30', '30 minutes']] as [$units, $count, $start, $long]) {
            $times = array_map(fn (int $day) => $this->time($day, $day === $count ? $start : '08:00'), range(1, $count));
            $this->add($this->subject('Cooking', $units), $times)->assertStatus(422)
                ->assertJsonPath('errors', ['schedules.'.($count - 1).'.starts_at' => ["{$long} from here ends after midnight. Choose an earlier start."]]);
        }
    }

    public function test_removing_a_time_makes_the_others_longer(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $room = $this->room('Room 101', 30);
        [$monday, $wednesday, $friday] = array_map(fn (int $day) => $this->time($day, '08:00', $room), [1, 3, 5]);
        $uuid = $this->add($this->subject('Cooking'), [$monday, $wednesday])->assertCreated()->json('data.uuid');
        $other = $this->add($this->subject('Math', 1.5), [$this->time(1, '10:00', $room)])->assertCreated()->json('data.uuid');
        $save = fn (array ...$times) => $this->putJson("/api/classes/{$uuid}", ['schedules' => $times]);
        $ends = fn () => CourseClass::firstWhere('uuid', $uuid)->schedules->pluck('ends_at')->all();

        // Monday alone would take until eleven, and Math is there at ten.
        $save($monday)->assertStatus(422)->assertJsonPath('errors', ['schedules.0.room_uuid' => ['Room 101 is used by Math 1A on Monday, 10:00-11:30 AM. Choose another room or time.']]);
        $this->assertSame(['09:30', '09:30'], $ends());
        // One more makes them shorter, and the room is free sooner.
        $save($monday, $wednesday, $friday)->assertOk()->assertJsonPath('data.schedules.*.ends_at', ['09:00', '09:00', '09:00']);
        $this->putJson("/api/classes/{$other}", ['schedules' => [$this->time(1, '09:00', $room)]])->assertOk();
        $save($monday, $wednesday)->assertOnlyJsonValidationErrors('schedules.0.room_uuid');
        $this->deleteJson("/api/classes/{$other}")->assertNoContent();
        $save($monday)->assertOk()->assertJsonPath('data.schedules.*.ends_at', ['11:00']);

        // The longer ones can also overlap with each other, or end too late.
        $save($monday, $this->time(1, '09:00'), $wednesday)->assertOk();
        $save($monday, $this->time(1, '09:00'))->assertJsonPath('errors', ['schedules.1.starts_at' => ['This overlaps with another time on Monday.']]);
        $save($monday, $this->time(5, '22:00'))->assertOk();
        $save($this->time(5, '22:00'))->assertJsonPath('errors', ['schedules.0.starts_at' => ['3 hours from here ends after midnight. Choose an earlier start.']]);
    }

    public function test_other_units_change_the_times_of_its_classes(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $room = $this->room('Room 101', 30);
        [$computing, $cooking] = [$this->subject('Introduction to Computing', 1.5), $this->subject('Cooking', 1.5)];
        $a = $this->add($computing, [$this->time(1, '08:00', $room), $this->time(2, '08:00')])->assertCreated()->assertJsonPath('data.schedules.*.ends_at', ['08:45', '08:45'])->json('data.uuid');
        $once = $this->add($computing, [$this->time(4, '08:00', $room)])->assertCreated()->json('data.uuid');
        $old = $this->classOf($computing, User::factory()->teacher()->create(), [], $this->term('Old', '2024-06-01', false));
        $old->schedules()->create(['day' => 1, 'starts_at' => '08:00', 'ends_at' => '09:30', 'room_id' => $room->id]);
        $units = fn (mixed $units, array $more = []) => $this->putJson("/api/courses/{$computing->uuid}", ['units' => $units, ...$more]);
        $ends = fn (?string $uuid = null) => CourseClass::firstWhere('uuid', $uuid ?? $a)->schedules->pluck('ends_at')->all();

        // Each class splits them over its own times. Closed terms stay as they were.
        $units(3)->assertOk()->assertJsonPath('data.units', 3);
        $this->assertSame([['09:30', '09:30'], ['11:00']], [$ends(), $ends($once)]);
        $this->assertSame(['09:30'], $old->schedules()->get()->pluck('ends_at')->all());
        $units(2.5)->assertOk();
        $this->assertSame([['09:15', '09:15'], ['10:30']], [$ends(), $ends($once)]);
        $units('1.5')->assertOk();
        $this->assertSame([['08:45', '08:45'], ['09:30']], [$ends(), $ends($once)]);
        $this->deleteJson("/api/classes/{$once}")->assertNoContent();

        // In the way of another course: nothing is saved, not even the title.
        $b = $this->add($cooking, [$this->time(1, '09:00', $room)])->assertCreated()->json('data.uuid');
        $units(3, ['title' => 'Computing'])->assertStatus(422)->assertJsonPath('errors', ['units' => [
            'Room 101 is used by Cooking 1A on Monday, 9:00-10:30 AM, when Computing 1A would be there too. Change one of their times or rooms first.',
        ]]);
        $this->assertSame(['08:45', '08:45'], $ends());
        $this->assertSame([1.5, 'Introduction to Computing'], [$computing->fresh()->units, $computing->fresh()->title]);
        $units(2)->assertOk();
        $units(1.5)->assertOk();
        $this->deleteJson("/api/classes/{$b}")->assertNoContent();

        // Of another class of the course, which gets longer too.
        $c = $this->add($computing, [$this->time(1, '08:45', $room)])->assertCreated()->assertJsonPath('data.code', '1B')->json('data.uuid');
        $units(3)->assertOnlyJsonValidationErrors('units');
        $this->deleteJson("/api/classes/{$c}")->assertNoContent();

        // Of the class itself, and of midnight.
        $this->putJson("/api/classes/{$a}", ['schedules' => [$this->time(1, '08:00', $room), $this->time(1, '08:45')]])->assertOk();
        $units(3)->assertJsonPath('errors', ['units' => ['The times of Introduction to Computing 1A on Monday would overlap. Change them first.']]);
        $this->putJson("/api/classes/{$a}", ['schedules' => [$this->time(5, '21:00')]])->assertOk();
        $units(3)->assertJsonPath('errors', ['units' => ['Introduction to Computing 1A on Friday, 9:00 PM would end after midnight. Choose an earlier start for it first.']]);
        // Fewer units are always fine, and so is anything else about the course.
        $units(1)->assertOk();
        $this->putJson("/api/courses/{$computing->uuid}", ['title' => 'Computing', 'units' => 1])->assertOk();
    }

    public function test_a_class_has_no_more_students_than_chairs(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $course = $this->subject('Cooking');
        // Without a room there is no maximum, unless one is entered.
        $this->add($course, [])->assertCreated()->assertJsonPath('data.max_students', null);
        [$small, $big, $one] = [$this->room('Room 101', 30), $this->room('Hall', 60), $this->room('Office', 1)];
        $both = [$this->time(1, '08:00', $big), $this->time(2, '08:00', $small)];

        $this->add($course, [], ['max_students' => 500])->assertCreated()->assertJsonPath('data.max_students', 500);
        foreach ([0, 501, 1.5, 'many'] as $wrong) {
            $this->add($course, [], ['max_students' => $wrong])->assertOnlyJsonValidationErrors('max_students');
        }

        // With rooms the smallest one decides.
        $this->add($course, $both, ['max_students' => 31])->assertStatus(422)->assertJsonPath('errors', ['max_students' => ['Room 101 has 30 chairs. Enter up to 30, or choose a bigger room.']]);
        $this->add($course, [$this->time(1, '08:00', $one)], ['max_students' => 2])->assertJsonPath('errors.max_students.0', 'Office has 1 chair. Enter up to 1, or choose a bigger room.');
        $uuid = $this->add($course, $both)->assertCreated()->assertJsonPath('data.max_students', 30)->json('data.uuid');
        $save = fn (array $data) => $this->putJson("/api/classes/{$uuid}", $data);
        $save(['max_students' => 25])->assertOk()->assertJsonPath('data.max_students', 25)->assertJsonCount(2, 'data.schedules');
        $save(['max_students' => 31])->assertOnlyJsonValidationErrors('max_students');
        $save(['teacher_uuid' => null])->assertOk()->assertJsonPath('data.max_students', 25);
        $save(['max_students' => null])->assertOk()->assertJsonPath('data.max_students', 30);
        $save(['schedules' => [$both[0]], 'max_students' => 60])->assertOk()->assertJsonPath('data.max_students', 60);
        // A smaller room needs a lower maximum.
        $save(['schedules' => $both])->assertOnlyJsonValidationErrors('max_students');
        $save(['schedules' => $both, 'max_students' => 30])->assertOk();
        $save(['schedules' => [], 'max_students' => null])->assertOk()->assertJsonPath('data.max_students', null);
        $this->assertContains(500, $this->getJson('/api/classes')->json('data.*.max_students'));
    }

    public function test_a_room_in_use_keeps_its_chairs(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $room = $this->room('Room 101', 5);
        [$ana, $ben] = User::factory()->student()->count(2)->create();
        $course = $this->subject('Introduction to Computing');
        $uuid = $this->add($course, [$this->time(1, '08:00', $room)], ['max_students' => 4])->assertCreated()->json('data.uuid');
        $class = CourseClass::firstWhere('uuid', $uuid);
        $save = fn (array $data) => $this->putJson("/api/rooms/{$room->uuid}", $data);
        $seats = fn (array $chairs) => app(SeatRepository::class)->replace($class, $room, $chairs);
        $seats([$ana->id => '1-1', $ben->id => '1-5']);

        $save(['chairs' => ['1-1', '1-2', '1-3']])->assertStatus(422)->assertJsonPath('errors', ['chairs' => ['Introduction to Computing 1A meets here with up to 4 students. Keep at least 4 chairs, or lower its maximum first.']]);
        $save(['is_active' => false])->assertStatus(422)->assertJsonPath('errors', ['is_active' => ['Introduction to Computing 1A meets here. Choose another room for it first.']]);
        $this->assertDatabaseCount('class_seats', 2);
        // Who had a chair that is gone has none, the others keep theirs.
        $save(['chairs' => ['1-4', '1-1', '1-2', '1-3'], 'name' => 'Room 102'])->assertOk()->assertJsonCount(4, 'data.chairs')->assertJsonPath('data.times.0.class.uuid', $uuid);
        $this->assertDatabaseCount('class_seats', 1)->assertDatabaseHas('class_seats', ['student_id' => $ana->id, 'chair' => '1-1']);

        // The seats stay as long as the class uses the room.
        $this->putJson("/api/classes/{$uuid}", ['schedules' => [$this->time(2, '08:00', $room)]])->assertOk();
        $this->assertDatabaseCount('class_seats', 1);
        $this->putJson("/api/classes/{$uuid}", ['schedules' => [$this->time(2, '08:00')]])->assertOk();
        $this->assertDatabaseCount('class_seats', 0);
        $save(['chairs' => ['1-1'], 'is_active' => false])->assertOk();

        // Classes of a closed term don't meet anymore.
        $save(['chairs' => ['1-1', '1-2'], 'is_active' => true])->assertOk();
        $this->putJson("/api/classes/{$uuid}", ['schedules' => [$this->time(2, '08:00', $room)], 'max_students' => 2])->assertOk();
        $class->term->update(['is_open' => false]);
        $save(['chairs' => ['1-1'], 'is_active' => false])->assertOk();
    }

    public function test_the_sample_classes_have_rooms(): void
    {
        $this->seed([BsitSeeder::class, EnrollmentSampleSeeder::class, EnrollmentSampleSeeder::class]);
        $this->assertSame(['Room 101' => 30, 'Room 102' => 30, 'Room 201' => 24], Room::orderBy('name')->get()->mapWithKeys(fn (Room $room) => [$room->name => count($room->chairs)])->all());
        $classes = CourseClass::with('schedules')->get();
        $this->assertCount(15, $classes);
        foreach ($classes as $class) {
            $this->assertCount(1, $class->schedules);
            $this->assertSame($class->code === '2A' ? 24 : 30, $class->max_students);
        }
        // Nobody teaches two classes at the same time.
        $this->assertCount(15, $classes->unique(fn (CourseClass $class) => "{$class->teacher_id} {$class->schedules[0]->day} {$class->schedules[0]->starts_at}"));
    }

    /** One row of chairs. */
    private function room(string $name, int $chairs = 2, ?School $school = null): Room
    {
        return Room::create([
            'school_id' => ($school ?? UserFactory::school())->id, 'name' => $name, 'rows_count' => 1, 'columns_count' => $chairs,
            'chairs' => array_map(fn (int $column) => "1-{$column}", range(1, $chairs)),
        ]);
    }

    private function subject(string $title, float $units = 3): Course
    {
        $this->term();
        UserFactory::school();

        return Course::create(['code' => fake()->unique()->bothify('R-####'), 'title' => $title, 'units' => $units]);
    }

    private function time(int $day, string $start, ?Room $room = null): array
    {
        return ['day' => $day, 'starts_at' => $start, 'room_uuid' => $room?->uuid];
    }

    /** A new class for the first year, as the website adds it. */
    private function add(Course $course, array $times, array $more = []): TestResponse
    {
        return $this->postJson("/api/courses/{$course->uuid}/classes", ['year' => 1, 'schedules' => $times, ...$more]);
    }
}

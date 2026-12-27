<?php

namespace Tests\Feature;

use App\Models\CourseClass;
use App\Models\Room;
use App\Models\School;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Which chair the students of a class have. */
class SeatTest extends TestCase
{
    private User $teacher;

    private User $ana;

    private User $ben;

    private CourseClass $class;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->teacher = User::factory()->teacher()->create();
        $this->ana = User::factory()->student()->create(['first_name' => 'Ana', 'last_name' => 'Zamora']);
        $this->ben = User::factory()->student()->create(['first_name' => 'Ben', 'last_name' => 'Alba']);
        $this->class = $this->firstClass($this->course($this->teacher, [$this->ana, $this->ben]));
        $this->room = $this->room('Room 10');
        $this->meetsIn($this->class, $this->room);
    }

    public function test_the_teacher_gives_chairs(): void
    {
        $lab = $this->room('Room 9');
        $this->room('Not Used');
        $this->meetsIn($this->class, $lab, 2);
        $this->meetsIn($this->class, $lab, 3);
        $plan = [
            'uuid' => $this->room->uuid, 'name' => 'Room 10', 'floor' => 2, 'rows_count' => 2, 'columns_count' => 10, 'chairs' => ['1-2', '1-10', '2-1'], 'seats' => [],
        ];
        $this->actingAs($this->teacher);
        $this->getJson($this->url())->assertOk()->assertExactJson(['data' => [
            'can_assign' => true,
            'students' => array_map(fn (User $student) => ['uuid' => $student->uuid, 'name' => $student->name, 'student_number' => $student->student->student_number], [$this->ben, $this->ana]),
            'rooms' => [[...$plan, 'uuid' => $lab->uuid, 'name' => 'Room 9'], $plan],
        ]]);

        $this->assign(['1-10' => $this->ana, '1-2' => $this->ben])->assertOk()
            ->assertJsonPath('data.rooms.0.seats', [])
            ->assertJsonPath('data.rooms.1.seats', [['chair' => '1-2', 'student_uuid' => $this->ben->uuid], ['chair' => '1-10', 'student_uuid' => $this->ana->uuid]]);
        // Another chair in the other room.
        $this->assign(['2-1' => $this->ana], $lab)->assertJsonPath('data.rooms.0.seats.0.chair', '2-1')->assertJsonCount(2, 'data.rooms.1.seats');
        // They change places, then nobody has one.
        $this->assign(['1-2' => $this->ana, '1-10' => $this->ben])->assertJsonPath('data.rooms.1.seats.*.student_uuid', [$this->ana->uuid, $this->ben->uuid]);
        $this->assign([])->assertOk()->assertJsonPath('data.rooms.1.seats', [])->assertJsonCount(1, 'data.rooms.0.seats');
    }

    public function test_wrong_seats_are_refused(): void
    {
        $stranger = User::factory()->student()->create();
        $this->actingAs($this->teacher);
        $this->assign(['1-2' => $this->ana])->assertOk();
        $save = fn (array $seats) => $this->putJson($this->url($this->room), ['seats' => array_map(fn (array $seat) => ['chair' => $seat[0], 'student_uuid' => $seat[1]], $seats)])->assertStatus(422);

        $save([['1-2', $this->ben->uuid], ['1-1', $this->ana->uuid]])->assertJsonPath('errors', ['seats.1.chair' => ["This chair isn't in Room 10 anymore. Load the page again."]]);
        $save([['1-2', $stranger->uuid]])->assertJsonPath('errors', ['seats.0.student_uuid' => ["This student isn't in this class anymore. Load the page again."]]);
        $save([['1-2', $this->ben->uuid], ['1-2', $this->ana->uuid]])->assertJsonPath('errors', ['seats.0.chair' => ['Give this chair to only one student.'], 'seats.1.chair' => ['Give this chair to only one student.']]);
        $save([['1-2', $this->ben->uuid], ['2-1', strtoupper($this->ben->uuid)]])->assertJsonPath('errors.seats.1.student_uuid', null)->assertJsonValidationErrors(['seats.0.student_uuid', 'seats.1.student_uuid']);
        $save([['', 'nobody']])->assertJsonValidationErrors(['seats.0.chair', 'seats.0.student_uuid']);
        $this->putJson($this->url($this->room), [])->assertJsonValidationErrors('seats');
        // A room this class doesn't use.
        $this->assign(['1-2' => $this->ana], $this->room('Room 11'))->assertStatus(422)->assertJsonPath('message', "This class doesn't meet in that room anymore. Load the page again.");
        $this->assertSame([[$this->ana->id, '1-2']], $this->seats());
    }

    public function test_who_sees_and_changes_them(): void
    {
        $far = School::create(['name' => 'Far School', 'code' => 'FAR']);
        $try = fn () => [$this->getJson($this->url())->status(), $this->assign(['1-2' => $this->ana])->status()];
        $this->assertSame([401, 401], $try());

        $admin = User::factory()->admin('school_admin');
        $registrar = User::factory()->admin('school_registrar');
        foreach ([User::factory(), User::factory()->teacher(), User::factory()->admin('school_cashier'), (clone $admin)->inSchool($far), (clone $registrar)->inSchool($far)] as $someone) {
            $this->actingAs($someone->create());
            $this->assertSame([403, 403], $try());
        }
        $this->actingAs($this->ana);
        $this->assertSame([403, 403], $try());
        $this->actingAs($registrar->create());
        $this->assertSame([200, 403], $try());
        $this->getJson($this->url())->assertJsonPath('data.can_assign', false);
        foreach ([$admin->create(), User::factory()->admin()->create(), $this->teacher] as $someone) {
            $this->actingAs($someone);
            $this->assertSame([200, 200], $try());
            $this->getJson($this->url())->assertJsonPath('data.can_assign', true);
        }

        // Then nobody changes them, but they can still be seen.
        $this->term()->update(['is_open' => false]);
        $this->assign([])->assertStatus(422)->assertJsonPath('message', "2026-2027 is closed, so its classes can't change anymore.");
        $this->getJson($this->url())->assertJsonPath('data.can_assign', false)->assertJsonCount(1, 'data.rooms.0.seats');
    }

    public function test_who_leaves_the_class_loses_the_chair(): void
    {
        $other = $this->classOf($this->class->course, $this->teacher);
        $cooking = $this->firstClass($this->course($this->teacher, [$this->ana, $this->ben], 'Cooking'));
        foreach ([$other, $cooking] as $class) {
            $this->meetsIn($class, $this->room, 4);
        }
        $this->actingAs(User::factory()->admin()->create());
        $give = fn (CourseClass $class) => $this->putJson("/api/classes/{$class->uuid}/seats/{$this->room->uuid}", ['seats' => [
            ['chair' => '1-2', 'student_uuid' => $this->ana->uuid], ['chair' => '2-1', 'student_uuid' => $this->ben->uuid],
        ]])->assertOk();
        $give($this->class);
        $give($cooking);

        // Ana moves. Everyone else, and she in her other class, stay where they are.
        $this->postJson('/api/enrollments', ['student_uuids' => [$this->ana->uuid], 'class_uuids' => [$other->uuid, $cooking->uuid]])->assertExactJson(['enrolled' => 0, 'moved' => 1]);
        $this->assertSame([[$this->ben->id, '2-1']], $this->seats());
        $this->assertCount(2, $this->seats($cooking));
        $this->postJson("/api/classes/{$other->uuid}/students", ['student_uuids' => [$this->ana->uuid]])->assertExactJson(['enrolled' => 0]);

        $this->deleteJson("/api/classes/{$this->class->uuid}/students/{$this->ben->uuid}")->assertNoContent();
        $this->assertSame([], $this->seats());
        $this->assertCount(2, $this->seats($cooking));
    }

    private function room(string $name): Room
    {
        return Room::create(['school_id' => UserFactory::school()->id, 'name' => $name, 'floor' => 2, 'rows_count' => 2, 'columns_count' => 10, 'chairs' => ['1-2', '1-10', '2-1']]);
    }

    private function meetsIn(CourseClass $class, Room $room, int $day = 1): void
    {
        $class->schedules()->create(['day' => $day, 'starts_at' => '08:00', 'ends_at' => '11:00', 'room_id' => $room->id]);
    }

    private function url(?Room $room = null): string
    {
        return "/api/classes/{$this->class->uuid}/seats".($room ? "/{$room->uuid}" : '');
    }

    /** @param  array<string, User>  $seats  by chair */
    private function assign(array $seats, ?Room $room = null)
    {
        return $this->putJson($this->url($room ?? $this->room), [
            'seats' => collect($seats)->map(fn (User $student, string $chair) => ['chair' => $chair, 'student_uuid' => $student->uuid])->values()->all(),
        ]);
    }

    /** @return array<array{0: int, 1: string}> */
    private function seats(?CourseClass $class = null): array
    {
        return DB::table('class_seats')->where('class_id', ($class ?? $this->class)->id)->orderBy('chair')->get()->map(fn (object $seat) => [$seat->student_id, $seat->chair])->all();
    }
}

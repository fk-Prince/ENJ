<?php

namespace Database\Seeders;

use App\Models\CourseClass;
use App\Models\Room;
use App\Models\School;
use App\Models\User;
use App\Repository\RoomRepository;
use App\Repository\UserRepository;
use App\Service\ClassScheduleService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * SAMPLE data for the enrollment: a registrar and a cashier in Davao City, three rooms, and when the sample classes of BsitSeeder meet.
 * Within a section, and for one teacher, no two classes overlap. A class that has a schedule already keeps it.
 * Not run by "db:seed", only by: php artisan db:seed --class=EnrollmentSampleSeeder
 */
class EnrollmentSampleSeeder extends Seeder
{
    private const STAFF = [
        ['first_name' => 'Carmela', 'last_name' => 'Reyes', 'email' => 'carmela.reyes@enj.example', 'login_id' => 'carmela.reyes', 'position' => 'Registrar', 'role' => 'school_registrar'],
        ['first_name' => 'Rowena', 'last_name' => 'Bautista', 'email' => 'rowena.bautista@enj.example', 'login_id' => 'rowena.bautista', 'position' => 'Cashier', 'role' => 'school_cashier'],
    ];

    /** The room of each section: its name, floor, rows of chairs and chairs in a row. The aisle is after the third chair. */
    private const ROOMS = ['1A' => ['Room 101', 1, 5, 7], '1B' => ['Room 102', 1, 5, 7], '2A' => ['Room 201', 2, 4, 7]];

    private const AISLE = 4;

    /** Each class meets once a week, on one of five days. */
    private const STARTS = ['08:00', '13:00'];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The sample data is not for the live website.');
        }

        DB::transaction(function () {
            $school = School::where('code', 'ENJ-DC')->sole();
            foreach (self::STAFF as $person) {
                if (User::where('email', $person['email'])->exists()) {
                    continue;
                }
                app(UserRepository::class)->create([...$person, 'password' => SampleSeeder::PASSWORD, 'school_id' => $school->id, 'school_ids' => [$school->id]]);
            }

            $rooms = array_map(fn (array $room) => $this->room($school, ...$room), self::ROOMS);
            $classes = CourseClass::with('course')->where('school_id', $school->id)->whereIn('code', array_keys(self::ROOMS))->doesntHave('schedules')->get();
            foreach ($classes as $class) {
                $course = array_search($class->course->code, BsitSeeder::courseCodes(), true);
                if ($course === false) {
                    continue;
                }
                $place = ($course * 3 + array_search($class->code, array_keys(self::ROOMS), true)) % 10;
                $times = [['day' => $place % 5 + 1, 'starts_at' => self::STARTS[intdiv($place, 5)], 'room_uuid' => $rooms[$class->code]->uuid]];
                $schedules = app(ClassScheduleService::class);
                $schedules->save($class, $times, $schedules->lockRooms($class, $times));
            }
        });
    }

    /** One with this name that is there already stays as it is. */
    private function room(School $school, string $name, int $floor, int $rows, int $columns): Room
    {
        $chairs = collect(range(1, $rows))->crossJoin(range(1, $columns))->reject(fn (array $place) => $place[1] === self::AISLE)->map(fn (array $place) => implode('-', $place))->values()->all();

        return Room::where('school_id', $school->id)->where('name', $name)->first()
            ?? app(RoomRepository::class)->create(['school_id' => $school->id, 'name' => $name, 'floor' => $floor, 'rows_count' => $rows, 'columns_count' => $columns, 'chairs' => $chairs]);
    }
}

<?php

namespace App\Repository;

use App\Models\CourseClass;
use App\Models\Room;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Which chair the students of a class have, in each room it uses. */
class SeatRepository
{
    /** @param  array<int, string>  $chairs  the chair of each student id, all of them from now on */
    public function replace(CourseClass $class, Room $room, array $chairs): void
    {
        DB::table('class_seats')->where('class_id', $class->id)->where('room_id', $room->id)->delete();
        DB::table('class_seats')->insert(collect($chairs)->map(fn (string $chair, int $studentId) => [
            'class_id' => $class->id, 'room_id' => $room->id, 'student_id' => $studentId, 'chair' => $chair,
        ])->values()->all());
    }

    /**
     * For students who leave these classes.
     *
     * @param  Collection<int, int>  $classIds
     * @param  Collection<int, int>  $studentIds
     */
    public function clear(Collection $classIds, Collection $studentIds): void
    {
        DB::table('class_seats')->whereIn('class_id', $classIds)->whereIn('student_id', $studentIds)->delete();
    }

    /** Forgets the seats in rooms the class doesn't use anymore. */
    public function keepRooms(CourseClass $class, array $roomIds): void
    {
        DB::table('class_seats')->where('class_id', $class->id)->whereNotIn('room_id', $roomIds)->delete();
    }

    /** Forgets the seats on chairs that were taken out of the room. */
    public function keepChairs(Room $room): void
    {
        DB::table('class_seats')->where('room_id', $room->id)->whereNotIn('chair', $room->chairs)->delete();
    }
}

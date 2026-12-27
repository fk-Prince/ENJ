<?php

namespace App\Service;

use App\Guard\ClassGuard;
use App\Models\CourseClass;
use App\Models\Room;
use App\Models\User;
use App\Repository\SeatRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Which chair each student of a class has, in every room the class uses. Nobody has to have one. */
class SeatService
{
    public function __construct(private SeatRepository $seatRepository, private ClassService $classService) {}

    /** The rooms with their chairs, and who sits where. See ClassSeats in api/types.ts. */
    public function seats(CourseClass $class, User $viewer): array
    {
        $seats = DB::table('class_seats')->join('users', 'users.id', '=', 'class_seats.student_id')->where('class_id', $class->id)
            ->get(['room_id', 'chair', 'users.uuid as student_uuid'])->groupBy('room_id');

        return [
            'can_assign' => $class->term->is_open && ClassGuard::canManage($viewer, $class),
            'students' => $this->classService->students($class)->toBase()
                ->map(fn (User $student) => [...$student->only(['uuid', 'name']), 'student_number' => $student->student?->student_number])->all(),
            'rooms' => $this->rooms($class)->get()->toBase()->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->map(fn (Room $room) => [
                ...$room->only(['uuid', 'name', 'floor', 'rows_count', 'columns_count', 'chairs']),
                'seats' => ($seats[$room->id] ?? collect())->sortBy('chair', SORT_NATURAL)->values()
                    ->map(fn (object $seat) => ['chair' => $seat->chair, 'student_uuid' => $seat->student_uuid])->all(),
            ])->all(),
        ];
    }

    /** @param  array<array{chair: string, student_uuid: string}>  $seats  All of them in this room, the others are forgotten. */
    public function assign(CourseClass $class, Room $room, array $seats): void
    {
        abort_unless($class->term->is_open, 422, "{$class->term->name} is closed, so its classes can't change anymore.");

        DB::transaction(function () use ($class, $room, $seats) {
            // The chairs stay as they are until this is saved. Read again, because they could have changed a moment ago.
            $room = $this->rooms($class)->whereKey($room->id)->sharedLock()->first()
                ?? abort(422, "This class doesn't meet in that room anymore. Load the page again.");
            CourseClass::withoutEagerLoads()->whereKey($class->id)->lockForUpdate()->first();
            $studentIds = $this->lockStudents($class);

            $problems = [];
            $chairs = [];
            foreach ($seats as $index => $seat) {
                $studentId = $studentIds[strtolower($seat['student_uuid'])] ?? null;
                if (! in_array($seat['chair'], $room->chairs, true)) {
                    $problems["seats.{$index}.chair"] = "This chair isn't in {$room->name} anymore. Load the page again.";
                }
                if ($studentId === null) {
                    $problems["seats.{$index}.student_uuid"] = "This student isn't in this class anymore. Load the page again.";
                } else {
                    $chairs[$studentId] = $seat['chair'];
                }
            }
            if ($problems) {
                throw ValidationException::withMessages($problems);
            }
            $this->seatRepository->replace($class, $room, $chairs);
        });
    }

    /** The ones it uses. */
    private function rooms(CourseClass $class): Builder
    {
        return Room::whereHas('schedules', fn (Builder $times) => $times->where('class_id', $class->id));
    }

    /**
     * Someone who removes or moves one of them waits, and then forgets the new seat too.
     *
     * @return Collection<string, int> The ids by uuid.
     */
    private function lockStudents(CourseClass $class): Collection
    {
        $ids = DB::table('enrollments')->where('class_id', $class->id)->orderBy('student_id')->lockForUpdate()->pluck('student_id');

        return User::withoutEagerLoads()->whereKey($ids)->pluck('id', 'uuid');
    }
}

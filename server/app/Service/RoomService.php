<?php

namespace App\Service;

use App\Enums\UserRole;
use App\Models\CourseClass;
use App\Models\Room;
use App\Models\School;
use App\Models\Term;
use App\Models\User;
use App\Repository\RoomRepository;
use App\Repository\SeatRepository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RoomService
{
    public function __construct(private RoomRepository $roomRepository, private SeatRepository $seatRepository, private SchoolService $schoolService) {}

    /**
     * Also the inactive ones, by school and then by name: Room 9 comes before Room 10.
     *
     * @param  array{term?: ?string, school?: ?string}  $filters
     */
    public function listRoom(User $user, array $filters): Collection
    {
        return Room::with($this->with($filters['term'] ?? null))
            ->unless($user->hasRole(UserRole::SuperAdmin), fn ($rooms) => $rooms->whereIn('school_id', $user->schoolIds()))
            ->when($filters['school'] ?? null, fn ($rooms, $uuid) => $rooms->whereHas('school', fn ($school) => $school->where('uuid', $uuid)))
            ->get()
            ->sort(fn (Room $a, Room $b) => strnatcasecmp($a->school->name, $b->school->name) ?: $a->school_id <=> $b->school_id ?: strnatcasecmp($a->name, $b->name))
            ->values();
    }

    public function details(Room $room, ?string $termUuid = null): Room
    {
        return $room->load($this->with($termUuid));
    }

    public function createRoom(array $data, User $user): Room
    {
        $data['school_id'] = $this->schoolService->idFor($user, $data['school_uuid'] ?? null);

        $room = DB::transaction(function () use ($data) {
            $this->requireFreeName($data['school_id'], $data['name']);
            $this->requireFloor($data['school_id'], $data['floor'] ?? null);
            $data['chairs'] = $this->arrange($data['chairs'], $data['rows_count'], $data['columns_count']);

            return $this->roomRepository->create(Arr::except($data, 'school_uuid'));
        });

        return $this->details($room);
    }

    public function updateRoom(Room $room, array $data): Room
    {
        $room = DB::transaction(function () use ($room, $data) {
            if (isset($data['name'])) {
                $this->requireFreeName($room->school_id, $data['name'], $room);
            }
            if (isset($data['floor']) && (int) $data['floor'] !== $room->floor) {
                $this->requireFloor($room->school_id, $data['floor']);
            }
            // Read again and locked: a class may get this room at the same moment, see ClassScheduleService.
            $room = Room::whereKey($room->id)->lockForUpdate()->firstOrFail();
            $before = count($room->chairs);
            $data['chairs'] = $this->arrange($data['chairs'] ?? $room->chairs, $data['rows_count'] ?? $room->rows_count, $data['columns_count'] ?? $room->columns_count);
            if (count($data['chairs']) < $before) {
                $this->requireEnoughChairs($room, count($data['chairs']));
            }
            if ($room->is_active && ! ($data['is_active'] ?? true) && $class = $this->classesIn($room)->first()) {
                throw ValidationException::withMessages(['is_active' => "{$class->fullName()} meets here. Choose another room for it first."]);
            }
            $this->roomRepository->update($room, $data);
            $this->seatRepository->keepChairs($room);

            return $room;
        });

        return $this->details($room);
    }

    /** What RoomResource needs. The times are of one term, and of terms at the same time of the year. */
    private function with(?string $termUuid): array
    {
        $term = $termUuid ? Term::where('uuid', $termUuid)->first() : Term::current();

        return ['school', 'schedules' => fn ($times) => $times->without('room')->with(['courseClass.course', 'courseClass.teacher'])
            ->when(
                $term,
                fn ($query) => $query->whereHas('courseClass.term', fn (Builder $terms) => $terms->overlapping($term)),
                fn ($query) => $query->whereRaw('false'),
            )
            ->orderBy('day')->orderBy('starts_at')->orderBy('id')];
    }

    /** Capitals don't make another name. */
    private function requireFreeName(int $schoolId, string $name, ?Room $room = null): void
    {
        // One at a time, so two admins can't add the same room together.
        School::whereKey($schoolId)->lock('for no key update')->first();
        if (Room::where('school_id', $schoolId)->whereRaw('lower(name) = lower(?)', [$name])->when($room, fn ($rooms) => $rooms->whereKeyNot($room->id))->exists()) {
            throw ValidationException::withMessages(['name' => 'This school already has a room with this name. Choose another name.']);
        }
    }

    /** Not every school says how many floors it has. */
    private function requireFloor(int $schoolId, ?int $floor): void
    {
        $floors = $floor === null ? null : School::whereKey($schoolId)->value('floors_count');
        if ($floors !== null && $floor > $floors) {
            throw ValidationException::withMessages(['floor' => "This school has {$floors} ".Str::plural('floor', $floors).". Enter up to {$floors}, or 0 for the ground floor."]);
        }
    }

    /**
     * From the front to the back, and from left to right.
     *
     * @param  array<string>  $chairs
     * @return array<string>
     */
    private function arrange(array $chairs, int $rows, int $columns): array
    {
        foreach ($chairs as $chair) {
            [$row, $column] = array_map(intval(...), explode('-', $chair));
            if ($row > $rows || $column > $columns) {
                throw ValidationException::withMessages(['chairs' => 'Some chairs are outside the room. Add rows or columns, or remove those chairs.']);
            }
        }
        // "2-5" and "2-10" are in the right order as numbers, not as text.
        natsort($chairs);

        return array_values($chairs);
    }

    private function requireEnoughChairs(Room $room, int $count): void
    {
        $class = $this->classesIn($room)->where('max_students', '>', $count)->reorder('max_students', 'desc')->orderBy('id')->first();
        if ($class) {
            $chairs = $class->max_students.' '.Str::plural('chair', $class->max_students);
            $students = $class->max_students.' '.Str::plural('student', $class->max_students);

            throw ValidationException::withMessages(['chairs' => "{$class->fullName()} meets here with up to {$students}. Keep at least {$chairs}, or lower its maximum first."]);
        }
    }

    /** @return Builder<CourseClass> The ones of open terms that use it. */
    private function classesIn(Room $room): Builder
    {
        return CourseClass::open()->with('course')->whereHas('schedules', fn ($times) => $times->where('room_id', $room->id))->orderBy('id');
    }
}

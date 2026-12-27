<?php

namespace App\Service;

use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\CourseClass;
use App\Models\Room;
use App\Models\Term;
use App\Models\TermEnrollment;
use App\Repository\ClassRepository;
use App\Repository\ClassScheduleRepository;
use App\Repository\SeatRepository;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** When and where classes meet. The units of the course are its hours a week, split evenly over the times of the class. A room is used by one class at a time, and a class has no more students than its rooms have chairs. */
class ClassScheduleService
{
    public const WRONG_ROOM = 'Choose a room of this school.';

    public function __construct(
        private ClassScheduleRepository $classScheduleRepository,
        private ClassRepository $classRepository,
        private SeatRepository $seatRepository,
        private FreeTimeService $freeTimeService,
    ) {}

    /**
     * The rooms the class uses, and the ones it will use. Call it before the class is saved: SeatService also locks the room first, so they don't get stuck on each other.
     *
     * @param  array<array{room_uuid?: ?string}>  $sent
     * @return EloquentCollection<int, Room>
     */
    public function lockRooms(CourseClass $class, array $sent): EloquentCollection
    {
        return $this->lock(fn ($rooms) => $rooms->whereIn('uuid', collect($sent)->pluck('room_uuid')->filter())->orWhereIn('id', $class->schedules()->pluck('room_id')->filter()));
    }

    /**
     * Call it in a transaction, once the class itself is saved and its course is locked.
     *
     * @param  array<array{day: int, starts_at: string, room_uuid?: ?string}>|null  $sent  all of them from now on, or null: they stay
     * @param  EloquentCollection<int, Room>  $rooms  from lockRooms()
     */
    public function save(CourseClass $class, ?array $sent, EloquentCollection $rooms): void
    {
        $before = $class->schedules()->get();
        $sent = collect($sent ?? $before->map->time())->map(fn (array $row) => [
            'day' => (int) $row['day'], 'starts_at' => $row['starts_at'], 'room_uuid' => isset($row['room_uuid']) ? mb_strtolower($row['room_uuid']) : null,
        ]);

        // Nobody has to solve anything about times they don't touch.
        $isChanged = $class->wasRecentlyCreated || $class->wasChanged(['term_id', 'school_id']) || ! $this->isSame($sent, $before);
        [$times, $errors] = [$before, []];
        if ($isChanged) {
            // All of them get longer or shorter when one is removed or added.
            $minutes = self::minutesEach($class->course->units, $sent->count());
            $times = $sent->map(fn (array $row) => new ClassSchedule([
                'day' => $row['day'], 'starts_at' => $row['starts_at'], 'ends_at' => $this->end($row['starts_at'], $minutes),
                'room_id' => $rooms->firstWhere('uuid', $row['room_uuid'])?->id,
            ]));
            $errors = $this->problems($class, $sent, $times, $rooms, $before, $minutes);
        }
        $used = $rooms->whereIn('uuid', $sent->pluck('room_uuid')->filter())->where('school_id', $class->school_id);
        $maximum = $this->maximum($class, $used, $isChanged, $errors);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        if ($isChanged) {
            $this->classScheduleRepository->replace($class, $times);
            $this->seatRepository->keepRooms($class, $used->modelKeys());
        }
        $this->classRepository->update($class, ['max_students' => $maximum]);
    }

    /**
     * Gives classes without any time a free one with a room, see FreeTimeService. When nothing is free, they stay without.
     * In a transaction, call it before the classes themselves are locked: the order is course, rooms, classes.
     *
     * @param  Collection<int, CourseClass>  $classes  Of one school and term. Whoever gets one of them now gets all of them.
     * @param  Collection<int, int>|TermEnrollment|null  $for  Who gets them now: ids of students, or an enrollment.
     */
    public function chooseMissing(Collection $classes, Collection|TermEnrollment|null $for = null): void
    {
        $missing = CourseClass::open()->whereKey($classes->pluck('id'))->doesntHave('schedules');
        $active = Room::where('school_id', $classes->first()?->school_id)->where('is_active', true);
        // Mostly there is nothing to do, so this is all it takes then.
        if ($missing->clone()->doesntExist() || $active->clone()->doesntExist()) {
            return;
        }
        $found = DB::transaction(function () use ($classes, $missing, $active, $for) {
            Course::whereKey($classes->pluck('course_id'))->orderBy('id')->lock('for no key update')->get();
            $rooms = $active->clone()->orderBy('id')->lockForUpdate()->get();
            // Read now, because someone else could have done the same while this one waited.
            $empty = $missing->clone()->with('course.programs')->orderBy('id')->get()->keyBy('id');
            $found = $this->freeTimeService->find($empty, $rooms, $classes->pluck('id'), $for);
            $this->classScheduleRepository->addAll($found);
            // Without a maximum, the room decides.
            foreach ($found->filter(fn (ClassSchedule $time, int $id) => $empty[$id]->max_students === null)->groupBy(fn (ClassSchedule $time) => count($time->room->chairs), true) as $chairs => $times) {
                $this->classRepository->setMaximum($times->keys(), $chairs);
            }

            return $found;
        });
        // Whoever called this goes on with the new times and maximums.
        EloquentCollection::make($classes->all())->load('schedules');
        foreach ($classes->filter(fn (CourseClass $class) => $class->max_students === null && $found->has($class->id)) as $class) {
            $class->setAttribute('max_students', count($found[$class->id]->room->chairs))->syncOriginalAttribute('max_students');
        }
    }

    /**
     * Where chooseMissing() would put one more time of the class, without saving anything. All of them share the hours then.
     *
     * @param  CourseClass  $class  With its course and term, as it would be saved.
     * @param  array<array{day: int, starts_at: string}>|null  $rows  Its other times. Null: the ones it has.
     */
    public function freeTime(CourseClass $class, ?array $rows): ?ClassSchedule
    {
        $rows = collect($rows ?? $class->schedules()->get()->map->time());
        $minutes = self::minutesEach($class->course->units, $rows->count() + 1);
        $own = $rows->map(fn (array $row) => new ClassSchedule([
            'day' => (int) $row['day'], 'starts_at' => $row['starts_at'], 'ends_at' => $this->end($row['starts_at'], $minutes) ?? '23:59',
        ]));

        $rooms = Room::where('school_id', $class->school_id)->where('is_active', true)->orderBy('id')->get();

        return $this->freeTimeService->find(collect([$class]), $rooms, collect(), null, $own)->first();
    }

    /** The units of the course changed, so its classes end at another time. In closed terms they stay as they were. Call it in the transaction that saves the course. */
    public function updateEnds(Course $course): void
    {
        $classes = $course->classes()->open()->has('schedules')->with('schedules')->get()->each->setRelation('course', $course);
        $rooms = $this->lock(fn ($rooms) => $rooms->whereIn('id', $classes->pluck('schedules')->collapse()->pluck('room_id')->filter()));
        $fail = fn (string $problem) => throw ValidationException::withMessages(['units' => $problem]);

        // All of them first, because classes of this course can also be in each other's way.
        foreach ($classes as $class) {
            $minutes = self::minutesEach($course->units, $class->schedules->count());
            foreach ($class->schedules as $time) {
                $end = $this->end($time->starts_at, $minutes)
                    ?? $fail("{$class->fullName()} on {$time->dayName()}, ".date('g:i A', strtotime($time->starts_at)).' would end after midnight. Choose an earlier start for it first.');
                $this->classScheduleRepository->update($time, ['ends_at' => $end]);
            }
        }
        foreach ($classes as $class) {
            foreach ($class->schedules as $i => $time) {
                if ($class->schedules->take($i)->contains(fn (ClassSchedule $before) => $time->overlaps($before))) {
                    $fail("The times of {$class->fullName()} on {$time->dayName()} would overlap. Change them first.");
                }
                if ($other = $this->otherIn($class, $time)) {
                    $fail($this->usedBy($rooms->find($time->room_id), $other).", when {$class->fullName()} would be there too. Change one of their times or rooms first.");
                }
            }
        }
    }

    /** After a term got other dates: null, or where one of its classes would now share a room at the same time with a class of another term. */
    public function roomProblem(Term $term): ?string
    {
        $this->lock(fn ($rooms) => $rooms->whereIn('id', ClassSchedule::whereHas('courseClass', fn ($class) => $class->where('term_id', $term->id))->whereNotNull('room_id')->select('room_id')));
        $times = ClassSchedule::with(['courseClass.course', 'courseClass.term'])->whereNotNull('room_id')
            ->whereHas('courseClass', fn ($class) => $class->where('term_id', $term->id))->orderBy('day')->orderBy('starts_at')->get();
        foreach ($times as $time) {
            if ($other = $this->otherIn($time->courseClass, $time)) {
                return $this->usedBy($time->room, $other).", when {$time->courseClass->fullName()} would be there too. Change one of their times or rooms first.";
            }
        }

        return null;
    }

    /** How long a class meets each time, when it meets this many times a week. */
    public static function minutesEach(float $units, int $times): int
    {
        return (int) round($units * 60 / max(1, $times));
    }

    /** Null when that is midnight or later. */
    private function end(string $start, int $minutes): ?string
    {
        [$hour, $minute] = array_map(intval(...), explode(':', $start));
        $end = $hour * 60 + $minute + $minutes;

        return $end < 24 * 60 ? sprintf('%02d:%02d', intdiv($end, 60), $end % 60) : null;
    }

    /** In the same order for everyone, so two people who save at the same moment wait for each other instead of getting stuck. */
    private function lock(Closure $which): EloquentCollection
    {
        return Room::where($which)->orderBy('id')->lockForUpdate()->get();
    }

    /** Whether these are the times the class has already, in any order. */
    private function isSame(Collection $sent, Collection $before): bool
    {
        $key = fn (array $time) => "{$time['day']} {$time['starts_at']} {$time['room_uuid']}";

        return $sent->map($key)->sort()->values()->all() === $before->map(fn (ClassSchedule $time) => $key($time->time()))->sort()->values()->all();
    }

    /**
     * @param  Collection<int, array{day: int, starts_at: string, room_uuid: ?string}>  $sent
     * @param  Collection<int, ClassSchedule>  $times  the same ones, with their ends and rooms
     * @param  int  $minutes  how long each of them takes
     * @return array<string, string> What is wrong, by field.
     */
    private function problems(CourseClass $class, Collection $sent, Collection $times, Collection $rooms, Collection $before, int $minutes): array
    {
        $errors = [];
        $fits = $times->filter(fn (ClassSchedule $time) => $time->getAttributes()['ends_at'] !== null);
        foreach ($times as $i => $time) {
            $room = $rooms->find($time->room_id);
            $mayUse = $room && $room->school_id === $class->school_id && ($room->is_active || $before->contains('room_id', $room->id));
            if ($sent[$i]['room_uuid'] !== null && ! $mayUse) {
                $errors["schedules.{$i}.room_uuid"] = self::WRONG_ROOM;
            }
            if (! $fits->has($i)) {
                $errors["schedules.{$i}.starts_at"] = $this->duration($minutes).' from here ends after midnight. Choose an earlier start.';
            } elseif ($fits->contains(fn (ClassSchedule $other, int $j) => $j < $i && $time->overlaps($other))) {
                $errors["schedules.{$i}.starts_at"] = "This overlaps with another time on {$time->dayName()}.";
            } elseif ($mayUse && $other = $this->otherIn($class, $time)) {
                $errors["schedules.{$i}.room_uuid"] = $this->usedBy($room, $other).'. Choose another room or time.';
            }
        }

        return $errors;
    }

    /** When another class uses the room at this time, in a term at the same time of the year. */
    private function otherIn(CourseClass $class, ClassSchedule $time): ?ClassSchedule
    {
        return $time->room_id === null ? null : ClassSchedule::with('courseClass.course')->where('room_id', $time->room_id)->whereNot('class_id', $class->id)
            ->where('day', $time->day)->where('starts_at', '<', $time->ends_at)->where('ends_at', '>', $time->starts_at)
            ->whereHas('courseClass.term', fn (Builder $terms) => $terms->overlapping($class->term))
            ->orderBy('starts_at')->first();
    }

    private function usedBy(Room $room, ClassSchedule $time): string
    {
        return "{$room->name} is used by {$time->courseClass->fullName()} on {$time->dayName()}, ".ClassSchedule::hours($time->starts_at, $time->ends_at);
    }

    /** Like "3 hours" and "1 hour 30 minutes". */
    private function duration(int $minutes): string
    {
        [$hours, $rest] = [intdiv($minutes, 60), $minutes % 60];

        return implode(' ', array_filter([$hours ? $hours.' '.Str::plural('hour', $hours) : null, $rest ? "{$rest} minutes" : null]));
    }

    /**
     * How many students the class can have: what was entered, or else the chairs of its smallest room.
     *
     * @param  Collection<int, Room>  $rooms
     */
    private function maximum(CourseClass $class, Collection $rooms, bool $isRoomNew, array &$errors): ?int
    {
        $room = $rooms->sortBy(fn (Room $room) => count($room->chairs))->first();
        $chairs = $room ? count($room->chairs) : null;
        if ($room && $class->max_students > $chairs && ($isRoomNew || $class->wasChanged('max_students'))) {
            $errors['max_students'] = "{$room->name} has {$chairs} ".Str::plural('chair', $chairs).". Enter up to {$chairs}, or choose a bigger room.";
        }

        return $class->max_students ?? $chairs;
    }
}

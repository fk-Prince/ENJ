<?php

namespace App\Service;

use App\Models\ClassSchedule;
use App\Models\CourseClass;
use App\Models\Room;
use App\Models\TermEnrollment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Finds when and where classes can meet one more time a week, so that nobody who is in one has something else then. It only looks: ClassScheduleService saves it. */
class FreeTimeService
{
    /** Monday to Saturday, on whole and half hours. In minutes after midnight. */
    private const DAYS = [1, 2, 3, 4, 5, 6];

    private const OPENS = 7 * 60;

    private const CLOSES = 21 * 60;

    private const STEP = 30;

    public function __construct(private ClassPlaceService $classPlaceService) {}

    /**
     * For each class: on the day on which its section has the fewest hours, then as early as possible, then in the smallest room that is big enough.
     * Everything is loaded once for all of them. One after the other, so they also avoid each other.
     *
     * @param  Collection<int, CourseClass>  $classes  Of one school and term, with their course and its programs. One that isn't saved yet can only be alone.
     * @param  Collection<int, Room>  $rooms  The active ones of the school.
     * @param  Collection<int, int>  $togetherIds  Classes that the same students get now.
     * @param  Collection<int, int>|TermEnrollment|null  $for  Who gets the classes now: ids of students, or an enrollment.
     * @param  Collection<int, ClassSchedule>|null  $own  Other times of the class, when there is only one class. They share its hours with the one that is found.
     * @return Collection<int, ClassSchedule> With the keys of the classes. A class without a free time is left out.
     */
    public function find(Collection $classes, Collection $rooms, Collection $togetherIds, Collection|TermEnrollment|null $for = null, ?Collection $own = null): Collection
    {
        if ($classes->isEmpty() || $rooms->isEmpty()) {
            return collect();
        }
        $own ??= collect();
        $needed = $this->needed($classes, $for);
        $sections = $this->sections($classes);
        $ofStudents = $this->ofStudents($classes, $for);
        $times = $this->times($classes, $rooms, $sections->concat($ofStudents)->collapse()->concat($togetherIds)->unique());

        $found = collect();
        foreach ($classes as $key => $class) {
            $ofSection = $times->whereIn('class_id', $sections[$key])->concat($own);
            $busy = $ofSection->concat($times->filter(fn (ClassSchedule $time) => $togetherIds->contains($time->class_id)
                || ($class->teacher_id !== null && $time->courseClass->teacher_id === $class->teacher_id)
                // Of the same course a student only has one class, so that one they leave.
                || ($ofStudents[$key]->contains($time->class_id) && $time->courseClass->only(['course_id', 'term_id']) !== $class->only(['course_id', 'term_id']))));
            $minutes = ClassScheduleService::minutesEach($class->course->units, $own->count() + 1);
            $time = $this->firstFree($class, $this->bigEnough($class, $rooms, $needed[$key]), $minutes, $ofSection, $busy, $times);
            if ($time) {
                $found[$key] = $time;
                $times->push($time);
            }
        }

        return $found;
    }

    /**
     * @param  Collection<int, Room>  $rooms  The best first.
     * @param  Collection<int, ClassSchedule>  $ofSection
     * @param  Collection<int, ClassSchedule>  $busy  When the class can't meet in any room.
     * @param  Collection<int, ClassSchedule>  $times
     */
    private function firstFree(CourseClass $class, Collection $rooms, int $minutes, Collection $ofSection, Collection $busy, Collection $times): ?ClassSchedule
    {
        foreach (collect(self::DAYS)->sortBy(fn (int $day) => $ofSection->where('day', $day)->sum(fn (ClassSchedule $time) => $time->minutes())) as $day) {
            [$busyToday, $inRooms] = [$busy->where('day', $day), $times->where('day', $day)->groupBy('room_id')];
            for ($start = self::OPENS; $start + $minutes <= self::CLOSES; $start += self::STEP) {
                $time = new ClassSchedule(['class_id' => $class->id, 'day' => $day, 'starts_at' => $this->clock($start), 'ends_at' => $this->clock($start + $minutes)]);
                $room = $busyToday->contains($time->overlaps(...)) ? null
                    : $rooms->first(fn (Room $room) => ! $inRooms->get($room->id, collect())->contains($time->overlaps(...)));
                if ($room) {
                    $time->room()->associate($room);

                    return $time->setRelation('courseClass', $class);
                }
            }
        }

        return null;
    }

    /**
     * With a maximum the smallest first. Without one the biggest first, because the room decides how many can be in the class.
     *
     * @param  Collection<int, Room>  $rooms
     * @return Collection<int, Room>
     */
    private function bigEnough(CourseClass $class, Collection $rooms, int $needed): Collection
    {
        return $rooms->toBase()->filter(fn (Room $room) => count($room->chairs) >= $needed)
            ->sortBy(fn (Room $room) => count($room->chairs), SORT_NUMERIC, $class->max_students === null)->values();
    }

    /**
     * How many chairs each class needs: its maximum, or else for everyone who has a place in it or gets one now.
     *
     * @return Collection<int, int>
     */
    private function needed(Collection $classes, Collection|TermEnrollment|null $for): Collection
    {
        $open = $classes->filter(fn (CourseClass $class) => $class->exists && $class->max_students === null);
        $isEnrollment = $for instanceof TermEnrollment;
        $taken = $open->isEmpty() ? collect() : $this->classPlaceService->taken($open, $isEnrollment ? $for : null);
        // Who is in it already doesn't need another chair.
        $inside = $open->isEmpty() || $isEnrollment || ! $for?->count() ? collect()
            : DB::table('enrollments')->whereIn('class_id', $open->pluck('id'))->whereIn('student_id', $for)->selectRaw('class_id, count(*) as total')->groupBy('class_id')->pluck('total', 'class_id');
        $new = $isEnrollment ? 1 : $for?->count() ?? 0;

        return $classes->map(fn (CourseClass $class) => $class->max_students ?? ($class->exists ? $taken[$class->id] + $new - ($inside[$class->id] ?? 0) : 0));
    }

    /**
     * When other classes meet, in terms at the same time of the year: in these rooms, with these teachers, and the ones with these ids.
     *
     * @return Collection<int, ClassSchedule>
     */
    private function times(Collection $classes, Collection $rooms, Collection $classIds): Collection
    {
        return ClassSchedule::query()->without('room')->with(['courseClass' => fn ($class) => $class->withoutEagerLoads()])
            ->whereNotIn('class_id', $classes->pluck('id')->filter())
            ->whereHas('courseClass.term', fn (Builder $terms) => $terms->overlapping($classes->first()->term))
            ->where(fn (Builder $any) => $any->whereIn('room_id', $rooms->pluck('id'))->orWhereIn('class_id', $classIds)
                ->orWhereHas('courseClass', fn (Builder $class) => $class->whereIn('teacher_id', $classes->pluck('teacher_id')->filter())))
            ->get()->toBase();
    }

    /** @return Collection<int, Collection<int, int>> The other classes of the section of each class, like all 1A of a program. */
    private function sections(Collection $classes): Collection
    {
        $all = CourseClass::withoutEagerLoads()->where($classes->first()->only(['school_id', 'term_id']))->whereIn('code', $classes->pluck('code')->unique())
            ->with('course.programs')->get()->toBase();

        return $classes->toBase()->map(fn (CourseClass $class) => $all->filter(fn (CourseClass $other) => $other->id !== $class->id && $other->code === $class->code
            && $other->course->programs->pluck('id')->intersect($class->course->programs->pluck('id'))->isNotEmpty())->pluck('id'));
    }

    /**
     * The other classes of whoever is in each class, chose it or gets it now.
     *
     * @return Collection<int, Collection<int, int>>
     */
    private function ofStudents(Collection $classes, Collection|TermEnrollment|null $for): Collection
    {
        $ids = $classes->pluck('id')->filter();
        $enrollment = $for instanceof TermEnrollment ? $for : null;
        $getting = collect($enrollment ? [$enrollment->student_id] : $for)->filter();
        $studentIds = $ids->isEmpty() ? $getting : $getting->concat(DB::table('enrollments')->whereIn('class_id', $ids)->pluck('student_id'))->unique();
        // One row for each class that an enrollment on its way chose. What the enrollment of now chose before doesn't count anymore.
        $coming = DB::table('term_enrollments as coming')->join('term_enrollment_classes as chosen', 'chosen.term_enrollment_id', '=', 'coming.id')
            ->whereIn('coming.status', ClassPlaceService::ON_THEIR_WAY)->when($enrollment, fn (QueryBuilder $others) => $others->where('coming.id', '!=', $enrollment->id))
            ->where(fn (QueryBuilder $any) => $any->whereIn('coming.student_id', $studentIds)
                ->orWhereIn('coming.id', fn (QueryBuilder $chose) => $chose->from('term_enrollment_classes')->select('term_enrollment_id')->whereIn('class_id', $ids)))
            ->get(['coming.id', 'coming.student_id', 'chosen.class_id']);
        $places = DB::table('enrollments')->whereIn('student_id', $studentIds->concat($coming->pluck('student_id')->filter())->unique())->get(['student_id', 'class_id']);

        // Someone new isn't a student yet, so then the enrollment stands for the person.
        $people = $places->concat($coming)->groupBy(fn (object $row) => $row->student_id ?? "enrollment {$row->id}")->map->pluck('class_id');
        $gets = $people->only($getting)->collapse();

        return $classes->toBase()->map(fn (CourseClass $class) => $people->filter(fn (Collection $theirs) => $theirs->contains($class->id))
            ->collapse()->concat($gets)->unique()->reject(fn (int $id) => $id === $class->id)->values());
    }

    private function clock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}

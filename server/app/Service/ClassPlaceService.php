<?php

namespace App\Service;

use App\Enums\EnrollmentStatus;
use App\Models\CourseClass;
use App\Models\TermEnrollment;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How full classes are. A class over its maximum can still get students while other classes of the course have places,
 * so only the classes of a course together can refuse someone.
 */
class ClassPlaceService
{
    /** These keep a place in the classes they chose. A draft doesn't yet, and once enrolled the student is in the class. */
    public const ON_THEIR_WAY = [EnrollmentStatus::Pending, EnrollmentStatus::Returned, EnrollmentStatus::Approved, EnrollmentStatus::Paid];

    /**
     * Students and enrollments on their way.
     *
     * @param  Collection<int, CourseClass>  $classes
     * @param  TermEnrollment|null  $except  Not counted, because it is about this one.
     * @return Collection<int, int> By class id.
     */
    public function taken(Collection $classes, ?TermEnrollment $except = null): Collection
    {
        $ids = $classes->pluck('id');
        $students = DB::table('enrollments')->whereIn('class_id', $ids)->selectRaw('class_id, count(*) as total')->groupBy('class_id')->pluck('total', 'class_id');
        $coming = $this->onTheirWay($ids)->when($except, fn (Builder $others) => $others->where('coming.id', '!=', $except->id))
            ->selectRaw('chosen.class_id, count(*) as total')->groupBy('chosen.class_id')->pluck('total', 'class_id');

        return $ids->mapWithKeys(fn (int $id) => [$id => ($students[$id] ?? 0) + ($coming[$id] ?? 0)]);
    }

    /** @param  Collection<int, int>  $taken  See taken(). */
    public function isFull(CourseClass $class, Collection $taken): bool
    {
        return $class->max_students !== null && $taken[$class->id] >= $class->max_students;
    }

    /**
     * In all classes of one course together. Null: one of them has no maximum, so there is always a place.
     *
     * @param  Collection<int, CourseClass>  $classes
     * @param  Collection<int, int>  $taken  See taken().
     */
    public function left(Collection $classes, Collection $taken): ?int
    {
        return $classes->contains(fn (CourseClass $class) => $class->max_students === null)
            ? null
            : max(0, $classes->sum('max_students') - $classes->sum(fn (CourseClass $class) => $taken[$class->id]));
    }

    /**
     * Why these students don't fit. Call it in a transaction: until it ends, others who want a place in these courses wait.
     *
     * @param  Collection<int, CourseClass>  $classes  With their course.
     * @param  Collection<int, int>  $studentIds
     * @return array<string>
     */
    public function studentProblems(Collection $classes, Collection $studentIds): array
    {
        return $this->problems($classes, fn (Collection $all) => $studentIds->diff($this->studentsWithPlace($all))->count(), $studentIds->count());
    }

    /**
     * The same for one enrollment.
     *
     * @param  Collection<int, CourseClass>  $classes  With their course.
     * @return array<string>
     */
    public function enrollmentProblems(Collection $classes, TermEnrollment $enrollment): array
    {
        $courses = $this->coursesWithPlace($enrollment);

        return $this->problems($classes, fn (Collection $all) => $courses->contains($all->first()->course_id) ? 0 : 1, 1, $enrollment);
    }

    /** @return Collection<int, int> The courses this enrollment, or its student, has a place in already. Another class of those needs no new one. */
    public function coursesWithPlace(TermEnrollment $enrollment): Collection
    {
        $here = fn (Builder $places) => $places->where('classes.term_id', $enrollment->term_id)->where('classes.school_id', $enrollment->school_id);
        $has = $enrollment->student_id
            ? $here(DB::table('enrollments')->join('classes', 'classes.id', '=', 'enrollments.class_id'))->where('enrollments.student_id', $enrollment->student_id)->pluck('classes.course_id')
            : collect();

        return in_array($enrollment->status, self::ON_THEIR_WAY, true)
            ? $has->concat($here(DB::table('term_enrollment_classes')->join('classes', 'classes.id', '=', 'term_enrollment_classes.class_id'))
                ->where('term_enrollment_id', $enrollment->id)->pluck('classes.course_id'))
            : $has;
    }

    /**
     * @param  Collection<int, CourseClass>  $classes
     * @param  Closure(Collection<int, CourseClass>): int  $needed  How many new places, given all classes of a course.
     * @param  int  $chosen  How many students this is about.
     * @return array<string>
     */
    private function problems(Collection $classes, Closure $needed, int $chosen, ?TermEnrollment $except = null): array
    {
        $all = $this->lockAll($classes);
        $taken = $this->taken($all, $except);

        return $classes->toBase()->map(function (CourseClass $class) use ($all, $taken, $needed, $chosen) {
            $ofCourse = $all->where('course_id', $class->course_id);
            $left = $this->left($ofCourse, $taken);
            $new = $left === null ? 0 : $needed($ofCourse);
            if ($left === null || $new <= $left) {
                return null;
            }
            $title = $class->course->title;
            if ($left === 0) {
                return "Every class of {$title} is full. Add a class or raise a maximum first.";
            }
            $places = $left === 1 ? '1 place' : "{$left} places";
            $who = $new === $chosen ? "you chose {$chosen} students" : "{$new} of the {$chosen} students you chose need one";

            return "{$title} has {$places} left, but {$who}. Choose fewer students, add a class or raise a maximum.";
        })->filter()->values()->all();
    }

    /**
     * Every class of these courses, at the same school in the same term. Always in the same order, so two people can't wait for each other.
     *
     * @param  Collection<int, CourseClass>  $classes  Of one school and term.
     * @return Collection<int, CourseClass>
     */
    private function lockAll(Collection $classes): Collection
    {
        return $classes->isEmpty() ? collect() : CourseClass::withoutEagerLoads()->where($classes->first()->only(['term_id', 'school_id']))
            ->whereIn('course_id', $classes->pluck('course_id'))->orderBy('id')->lockForUpdate()->get()->toBase();
    }

    /**
     * @param  Collection<int, CourseClass>  $classes
     * @return Collection<int, int> Who is in one of these classes, or has an enrollment on its way to one.
     */
    private function studentsWithPlace(Collection $classes): Collection
    {
        $ids = $classes->pluck('id');

        return DB::table('enrollments')->whereIn('class_id', $ids)->pluck('student_id')
            ->concat($this->onTheirWay($ids)->whereNotNull('coming.student_id')->pluck('coming.student_id'));
    }

    /**
     * Enrollments that chose these classes. Someone who is in a class of the course already isn't counted twice.
     *
     * @param  Collection<int, int>  $classIds
     */
    private function onTheirWay(Collection $classIds): Builder
    {
        return DB::table('term_enrollment_classes as chosen')
            ->join('term_enrollments as coming', 'coming.id', '=', 'chosen.term_enrollment_id')
            ->join('classes', 'classes.id', '=', 'chosen.class_id')
            ->whereIn('chosen.class_id', $classIds)->whereIn('coming.status', self::ON_THEIR_WAY)
            ->whereNotExists(fn (Builder $places) => $places->from('enrollments')->join('classes as current', 'current.id', '=', 'enrollments.class_id')
                ->whereColumn('enrollments.student_id', 'coming.student_id')->whereColumn('current.course_id', 'classes.course_id')
                ->whereColumn('current.term_id', 'classes.term_id')->whereColumn('current.school_id', 'classes.school_id'));
    }
}

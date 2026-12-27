<?php

namespace App\Repository;

use App\Enums\EnrollmentStatus;
use App\Models\CourseClass;
use App\Models\TermEnrollment;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** @extends BaseRepository<CourseClass> */
class ClassRepository extends BaseRepository
{
    public function __construct(private SeatRepository $seatRepository) {}

    protected function model(): string
    {
        return CourseClass::class;
    }

    /**
     * Someone who is in another class of the course this term moves to this one.
     *
     * @param  Collection<int, int>  $studentIds
     * @return Collection<int, int> The students who are new in this class.
     */
    public function enroll(CourseClass $class, Collection $studentIds): Collection
    {
        return $this->enrollInAll(collect([$class]), $studentIds)->pluck('student_id');
    }

    /**
     * The same for more classes at once, each of another course.
     *
     * @param  Collection<int, CourseClass>  $classes
     * @param  Collection<int, int>  $studentIds
     * @return Collection<int, array{student_id: int, class_id: int, is_moved: bool}> Only the places that are new.
     */
    public function enrollInAll(Collection $classes, Collection $studentIds): Collection
    {
        return DB::transaction(function () use ($classes, $studentIds) {
            $place = ['student_id', 'course_id', 'term_id'];
            $before = DB::table('enrollments')->whereIn('student_id', $studentIds)->whereIn('course_id', $classes->pluck('course_id'))
                ->get()->mapWithKeys(fn (object $row) => ["{$row->student_id} {$row->course_id} {$row->term_id}" => $row->class_id]);

            $new = $classes->toBase()->crossJoin($studentIds)->map(function (array $pair) use ($before) {
                [$class, $studentId] = $pair;

                return [
                    'student_id' => $studentId, 'course_id' => $class->course_id, 'term_id' => $class->term_id, 'class_id' => $class->id,
                    'old_class_id' => $before["{$studentId} {$class->course_id} {$class->term_id}"] ?? null,
                ];
            })->filter(fn (array $row) => $row['class_id'] !== $row['old_class_id'])->values();

            // The database takes a limited number of values at once.
            foreach ($new->chunk(1000) as $rows) {
                DB::table('enrollments')->upsert($rows->map(fn (array $row) => [...Arr::except($row, 'old_class_id'), 'enrolled_at' => now()])->values()->all(), $place, ['class_id']);
            }

            // Their chair was in the class they leave.
            foreach ($new->whereNotNull('old_class_id')->groupBy('old_class_id') as $classId => $rows) {
                $this->seatRepository->clear(collect([$classId]), $rows->pluck('student_id'));
            }
            if ($new->isNotEmpty()) {
                $this->followEnrolled($classes, $new->pluck('student_id')->unique());
            }

            return $new->map(fn (array $row) => ['student_id' => $row['student_id'], 'class_id' => $row['class_id'], 'is_moved' => $row['old_class_id'] !== null]);
        });
    }

    /** @param  Collection<int, int>  $classIds */
    public function setMaximum(Collection $classIds, int $maximum): void
    {
        CourseClass::whereKey($classIds)->update(['max_students' => $maximum]);
    }

    /** The classes someone gets once their enrollment is done, instead of the ones that were chosen before. */
    public function choose(TermEnrollment $enrollment, Collection $classes): void
    {
        $enrollment->classes()->sync($classes->pluck('id'));
        $enrollment->touch();
    }

    /**
     * Call it before classes are removed. Enrollments that chose one lose their status, so somebody chooses again instead of a subject that quietly disappears.
     *
     * @param  Collection<int, int>  $classIds
     */
    public function release(Collection $classIds): void
    {
        TermEnrollment::whereNot('status', EnrollmentStatus::Enrolled)
            ->whereHas('classes', fn ($classes) => $classes->whereIn('classes.id', $classIds))->update(['academic_status' => null]);
    }

    public function unenroll(CourseClass $class, User $student): void
    {
        DB::transaction(function () use ($class, $student) {
            $class->students()->detach($student->id);
            $this->seatRepository->clear(collect([$class->id]), collect([$student->id]));
            $this->followEnrolled(collect([$class]), collect([$student->id]));
        });
    }

    /**
     * An enrollment that is done shows the classes the student is really in, not the ones that were chosen once. Only for the courses of these classes.
     *
     * @param  Collection<int, CourseClass>  $classes
     * @param  Collection<int, int>  $studentIds
     */
    private function followEnrolled(Collection $classes, Collection $studentIds): void
    {
        [$courseIds, $termIds] = [$classes->pluck('course_id')->unique(), $classes->pluck('term_id')->unique()];
        $done = fn () => DB::table('term_enrollments')->where('term_enrollments.status', EnrollmentStatus::Enrolled)
            ->whereIn('term_enrollments.student_id', $studentIds)->whereIn('term_enrollments.term_id', $termIds);

        DB::table('term_enrollment_classes')->whereIn('term_enrollment_id', $done()->select('id'))
            ->whereIn('class_id', DB::table('classes')->whereIn('course_id', $courseIds)->select('id'))->delete();
        DB::table('term_enrollment_classes')->insertOrIgnoreUsing(['term_enrollment_id', 'class_id'], $done()
            ->join('enrollments', fn ($places) => $places->on('enrollments.student_id', '=', 'term_enrollments.student_id')->on('enrollments.term_id', '=', 'term_enrollments.term_id'))
            ->whereIn('enrollments.course_id', $courseIds)->select(['term_enrollments.id', 'enrollments.class_id']));
    }
}

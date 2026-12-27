<?php

namespace App\Repository;

use App\Models\CourseClass;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The grades of a student in a course and term, one row for each period. They stay when the student goes to another class of the course. */
class GradeRepository
{
    /** @param  array<array{student_id: int, period: string, grade: float|null}>  $grades  Null takes one away. */
    public function record(CourseClass $class, array $grades, User $by): void
    {
        $place = ['course_id' => $class->course_id, 'term_id' => $class->term_id];
        [$removed, $kept] = collect($grades)->partition(fn (array $row) => $row['grade'] === null);
        foreach ($removed as $row) {
            DB::table('grades')->where([...$place, 'student_id' => $row['student_id'], 'period' => $row['period']])->delete();
        }
        DB::table('grades')->upsert(
            $kept->map(fn (array $row) => [...$place, ...$row, 'recorded_by' => $by->id, 'created_at' => now(), 'updated_at' => now()])->values()->all(),
            ['student_id', 'course_id', 'term_id', 'period'], ['grade', 'recorded_by', 'updated_at'],
        );
    }
}

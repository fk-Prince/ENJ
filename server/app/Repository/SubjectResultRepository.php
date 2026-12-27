<?php

namespace App\Repository;

use App\Models\CourseClass;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** How a course ended for a student in one term. One row for each, so this is not about a model. */
class SubjectResultRepository
{
    /** @param  string|null  $result  "passed" or "failed". Null takes it away again. */
    public function record(int $studentId, CourseClass $class, ?string $result, User $by): void
    {
        $place = ['student_id' => $studentId, 'course_id' => $class->course_id, 'term_id' => $class->term_id];
        if ($result === null) {
            DB::table('subject_results')->where($place)->delete();

            return;
        }
        DB::table('subject_results')->upsert(
            [...$place, 'result' => $result, 'recorded_by' => $by->id, 'created_at' => now(), 'updated_at' => now()],
            array_keys($place), ['result', 'recorded_by', 'updated_at'],
        );
    }
}

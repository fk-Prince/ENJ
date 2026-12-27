<?php

namespace App\Repository;

use App\Models\Activity;
use App\Models\ClassActivity;
use App\Models\CourseClass;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** @extends BaseRepository<Activity> */
class ActivityRepository extends BaseRepository
{
    protected function model(): string
    {
        return Activity::class;
    }

    /** @param  array{given_at: mixed, due_at: mixed, allow_late: bool}  $data */
    public function schedule(CourseClass $class, Activity $activity, array $data): void
    {
        $row = new ClassActivity([...$data, 'class_id' => $class->id, 'activity_id' => $activity->id]);
        ClassActivity::upsert([$row->getAttributes()], ['class_id', 'activity_id'], array_keys($data));
    }

    /** For a section that has nothing to hand in any more. */
    public function clearDueDates(Activity $activity): void
    {
        ClassActivity::where('activity_id', $activity->id)->update(['due_at' => null]);
    }

    public function finish(Activity $activity, User $student, int $termId): void
    {
        DB::table('activity_completions')->insertOrIgnore(['activity_id' => $activity->id, 'student_id' => $student->id, 'term_id' => $termId, 'completed_at' => now()]);
    }

    public function unfinish(Activity $activity, User $student, int $termId): void
    {
        $activity->finishers()->wherePivot('term_id', $termId)->detach($student->id);
    }
}

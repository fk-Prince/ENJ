<?php

namespace App\Service;

use App\Enums\UserRole;
use App\Models\CourseClass;
use App\Models\Term;
use App\Models\User;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/** How the schools of an admin are doing together, in the newest open term. Super admins get all schools. */
class KpiService
{
    /** Percentages are null as long as there is nothing to count. */
    public function forAdmin(User $user): array
    {
        $term = Term::current();
        $students = User::managedBy($user)->withRole(UserRole::Student)->where('is_active', true);
        $total = $students->count();
        $work = $this->work($user, $term);

        return [
            'term' => $term,
            'students_count' => $total,
            'enrolled_count' => $term ? $total - $students->clone()->withoutClassIn($term)->count() : 0,
            'due_count' => $work->due_count,
            'on_time_count' => $work->on_time_count,
            'on_time_percent' => $work->due_count ? (int) round($work->on_time_count / $work->due_count * 100) : null,
            'graded_count' => $work->graded_count,
            'average_score' => $work->graded_count ? (int) round($work->average_score) : null,
            'waiting_count' => $work->waiting_count,
        ];
    }

    /** Everything with a score that is given to a class, once for each active student in that class. */
    private function work(User $user, ?Term $term): object
    {
        return DB::table('enrollments')
            ->whereIn('enrollments.class_id', CourseClass::visibleTo($user)->where('term_id', $term?->id)->select('classes.id'))
            ->join('users', fn (JoinClause $join) => $join->on('users.id', 'enrollments.student_id')->where('users.is_active', true))
            ->join('class_activities', fn (JoinClause $join) => $join->on('class_activities.class_id', 'enrollments.class_id')->whereNotNull('class_activities.given_at'))
            ->join('activities', fn (JoinClause $join) => $join->on('activities.id', 'class_activities.activity_id')->whereNotNull('activities.max_score'))
            ->leftJoin('submissions', fn (JoinClause $join) => $join
                ->on('submissions.activity_id', 'activities.id')
                ->on('submissions.student_id', 'enrollments.student_id')
                ->on('submissions.term_id', 'enrollments.term_id'))
            ->selectRaw('count(*) filter (where class_activities.due_at < ?) as due_count', [now()->utc()])
            ->selectRaw('count(*) filter (where class_activities.due_at < ? and submissions.submitted_at <= class_activities.due_at) as on_time_count', [now()->utc()])
            ->selectRaw('count(submissions.score) as graded_count')
            ->selectRaw('avg(submissions.score / nullif(activities.max_score, 0) * 100) as average_score')
            ->selectRaw('count(submissions.id) filter (where submissions.score is null) as waiting_count')
            ->first();
    }
}

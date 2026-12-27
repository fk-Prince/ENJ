<?php

namespace Database\Seeders;

use App\Models\CourseClass;
use App\Models\Submission;
use App\Models\User;
use App\Service\SubmissionService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * SAMPLE grades with feedback for the work of the students of BsitSeeder. In every class the last one keeps waiting, so "To grade" isn't empty.
 * Run by BsitSeeder, or alone: php artisan db:seed --class=BsitGradeSeeder
 */
class BsitGradeSeeder extends Seeder
{
    /** From this percentage on. */
    private const FEEDBACK = [
        94 => 'Excellent work. Clear and complete.',
        86 => 'Good work. Add one more example next time.',
        78 => 'Good start. Check your answers again before you hand in.',
        0 => 'You are on the way. Read the module again and ask me in class.',
    ];

    public function run(SubmissionService $submissions): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The sample data is not for the live website.');
        }

        DB::transaction(fn () => $this->grade($submissions));
    }

    private function grade(SubmissionService $submissions): void
    {
        $students = User::whereIn('email', BsitSeeder::studentEmails())->pluck('id');
        foreach (CourseClass::with('teacher')->whereNotNull('teacher_id')->whereHas('course', fn ($course) => $course->whereIn('code', BsitSeeder::courseCodes()))->orderBy('id')->get() as $index => $class) {
            $work = Submission::with('activity')->where('term_id', $class->term_id)->whereNotNull('file_id')
                ->whereIn('student_id', $class->students()->whereIn('users.id', $students)->select('users.id'))
                ->whereHas('activity', fn ($activity) => $activity->where('course_id', $class->course_id))->orderBy('activity_id')->orderBy('submitted_at')->get();

            foreach ($work->whereNotNull('graded_at')->whereNull('feedback') as $graded) {
                $graded->update(['feedback' => $this->feedback($graded, $graded->score)]);
            }
            foreach ($work->whereNull('graded_at')->groupBy('activity_id') as $waiting) {
                foreach ($waiting->slice(0, -1)->values() as $number => $one) {
                    $score = round($one->activity->max_score * (96 - ($number * 7 + $index * 5) % 23) / 100);
                    $submissions->grade($one, $class->teacher, $score, $this->feedback($one, $score));
                }
            }
        }
    }

    private function feedback(Submission $work, float $score): string
    {
        $percent = $score / $work->activity->max_score * 100;

        return collect(self::FEEDBACK)->first(fn (string $text, int $from) => $percent >= $from);
    }
}

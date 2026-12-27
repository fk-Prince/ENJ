<?php

namespace App\Service;

use App\Contracts\ImageStorage;
use App\Enums\GradePeriod;
use App\Models\CourseClass;
use App\Models\User;
use App\Repository\GradeRepository;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

/** The grades of each period, that the teacher of a class enters and the student sees in the portal. */
class GradeService
{
    public function __construct(private GradeRepository $gradeRepository, private ImageStorage $imageStorage) {}

    /** The periods of a class, and its students with what is entered. */
    public function ofClass(CourseClass $class): array
    {
        $students = $class->students()->with('student')->orderBy('last_name')->orderBy('first_name')->orderBy('users.id')->get();
        $grades = DB::table('grades')->where($class->only(['course_id', 'term_id']))->whereIn('student_id', $students->modelKeys())->get()->groupBy('student_id');

        return [
            'periods' => array_map(fn (GradePeriod $period) => ['value' => $period, 'label' => $period->label()], GradePeriod::forClass($class)),
            'students' => $students->toBase()->map(fn (User $student) => [
                ...$student->only(['uuid', 'name', 'initials']),
                'photo_url' => $this->imageStorage->url($student->photo_path),
                'student_number' => $student->student->student_number,
                'grades' => (object) ($grades[$student->id] ?? collect())->mapWithKeys(fn (stdClass $row) => [$row->period => (float) $row->grade])->all(),
            ])->all(),
        ];
    }

    /** @param  array<array{student_uuid: string, period: string, grade: float|int|string|null}>  $rows  Only what changed. */
    public function record(CourseClass $class, array $rows, User $by): void
    {
        abort_unless($class->term->is_open, 422, "{$class->term->name} is closed, so its grades can't change anymore.");
        $ids = $class->students()->pluck('users.id', 'users.uuid');
        $periods = array_column(GradePeriod::forClass($class), 'value');
        $grades = [];
        foreach ($rows as $index => $row) {
            $id = $ids[strtolower($row['student_uuid'])] ?? throw ValidationException::withMessages(["grades.{$index}.grade" => "This student isn't in this class anymore. Load the page again."]);
            if (! in_array($row['period'], $periods, true)) {
                throw ValidationException::withMessages(["grades.{$index}.grade" => 'This class has no grade for this period.']);
            }
            $grades["{$id} {$row['period']}"] = ['student_id' => $id, 'period' => $row['period'], 'grade' => $row['grade'] === null ? null : (float) $row['grade']];
        }
        DB::transaction(fn () => $this->gradeRepository->record($class, array_values($grades), $by));
    }

    /**
     * What a student sees of each of these classes: every period, also those without a grade yet.
     *
     * @param  Collection<int, CourseClass>  $classes
     */
    public function addTo(Collection $classes, User $student): void
    {
        $grades = DB::table('grades')->where('student_id', $student->id)->get()->keyBy(fn (stdClass $row) => "{$row->course_id} {$row->term_id} {$row->period}");
        foreach ($classes as $class) {
            $class->setRelation('grades', array_map(function (GradePeriod $period) use ($class, $grades) {
                $row = $grades["{$class->course_id} {$class->term_id} {$period->value}"] ?? null;

                return ['period' => $period, 'label' => $period->label(), 'grade' => $row ? (float) $row->grade : null, 'graded_at' => $row ? now()->parse($row->updated_at) : null];
            }, GradePeriod::forClass($class)));
        }
    }
}

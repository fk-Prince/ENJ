<?php

namespace App\Service;

use App\Enums\PricePlan;
use App\Models\Course;
use App\Models\Program;
use App\Repository\CourseRepository;
use App\Repository\ProgramRepository;
use App\Support\Money;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProgramService
{
    public function __construct(private ProgramRepository $programRepository, private CourseRepository $courseRepository) {}

    public function listProgram(): Collection
    {
        return Program::withCount('courses')->orderByDesc('is_active')->orderBy('level')->orderBy('name')->get();
    }

    /** With its courses, the other programs each of those is in, and what has to be passed first. */
    public function details(Program $program): Program
    {
        return $program->load(['courses.programs', 'courses.prerequisites'])->loadCount('courses');
    }

    public function createProgram(array $data): Program
    {
        // Together, so a course that can't be saved doesn't leave half a program behind.
        return DB::transaction(function () use ($data) {
            $program = $this->programRepository->create($this->fields(Arr::except($data, 'courses')));
            [$known, $new] = collect($data['courses'] ?? [])->partition(fn (array $course) => isset($course['uuid']));
            $this->programRepository->addCourses($program, [
                ...Course::whereIn('uuid', $known->pluck('uuid'))->pluck('id'),
                ...$new->map(fn (array $course) => $this->courseRepository->create(array_filter(Arr::only($course, ['code', 'title', 'units']), fn (mixed $value) => $value !== null))->id),
            ]);

            return $program;
        });
    }

    public function updateProgram(Program $program, array $data): Program
    {
        return $this->programRepository->update($program, $this->fields($data, $program));
    }

    /** The prices as columns. Without a price for an exam, there is no number of exams either. */
    private function fields(array $data, ?Program $program = null): array
    {
        $prices = Arr::mapWithKeys($data['prices'] ?? [], fn (mixed $price, string $plan) => [PricePlan::from($plan)->column() => $price]);
        $fields = [...Arr::except($data, 'prices'), ...$prices];
        $saved = ($program ? clone $program : new Program)->fill($fields);
        // Not for other changes, so a program from before this rule can still be turned off.
        if (Arr::hasAny($data, ['enrollment_fee', 'miscellaneous_fee', 'prices'])) {
            $this->requireFeesInPrices($saved);
        }

        return $saved->price_per_exam === null ? [...$fields, 'exams_per_term' => null] : $fields;
    }

    /** The fees are parts of the tuition, so it can't be less. The price of an exam is without them. */
    private function requireFeesInPrices(Program $program): void
    {
        $fees = $program->fees();
        $parts = implode(' and ', array_filter([$program->enrollment_fee > 0 ? 'the enrollment fee' : null, $program->miscellaneous_fee > 0 ? 'miscellaneous' : null]));
        $tooLow = array_filter(Arr::except($program->prices(), PricePlan::Exam->value), fn (?float $price) => $price !== null && $price < $fees);
        if ($tooLow) {
            throw ValidationException::withMessages(Arr::mapWithKeys($tooLow, fn (float $price, string $plan) => ["prices.{$plan}" => "The tuition includes {$parts}, so enter at least ".Money::peso($fees).'.']));
        }
    }
}

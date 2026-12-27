<?php

namespace App\Http\Requests;

use App\Enums\StudentType;
use App\Guard\TermEnrollmentGuard;
use App\Models\Course;
use App\Service\TermEnrollmentService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** Step 3 of an enrollment: the school before this one, and for transferees the subjects that count here. */
class SaveEnrollmentPreviousSchoolRequest extends FormRequest
{
    /** The ids of the program's courses by uuid. */
    private ?Collection $courses = null;

    public function authorize(): bool
    {
        TermEnrollmentGuard::requireChange($this->user(), $this->route('enrollment'));

        return true;
    }

    public function rules(): array
    {
        $type = $this->route('enrollment')->student_type;
        $required = fn (string ...$others) => $type->hasRecord() ? ['nullable', 'required_with:'.implode(',', $others)] : ['required'];

        return [
            'name' => [...$required('level', 'school_year'), 'string', 'max:150'],
            'level' => [...$required('name', 'school_year'), 'string', 'max:100'],
            'school_year' => ['bail', 'nullable', 'string', 'regex:/^\d{4}-\d{4}$/', $this->checkYears(...)],
            ...($type === StudentType::Transferee ? [
                'credits' => ['nullable', 'array', 'list', 'max:100'],
                'credits.*.course_uuid' => ['bail', 'required', 'uuid', 'distinct:ignore_case', Rule::in($this->filled('credits') ? $this->courses()->keys() : [])],
                'credits.*.title' => ['required', 'string', 'max:150'],
                'credits.*.grade' => ['required', 'string', 'max:20'],
                'credits.*.units' => ['bail', 'required', 'numeric', 'between:0.5,30', 'multiple_of:0.5'],
            ] : ['credits' => ['prohibited']]),
        ];
    }

    public function messages(): array
    {
        $texts = ['name' => 'Enter the name of the school.', 'level' => 'Enter the last level they completed.'];

        return [
            ...array_combine(['name.required', 'level.required'], $texts),
            ...array_combine(['name.required_with', 'level.required_with'], $texts),
            'school_year.regex' => 'Enter a school year like 2025-2026.',
            'credits.prohibited' => 'Only a transferee can have credited subjects.',
        ];
    }

    /** What to save. Null when it was left empty. */
    public function previousSchool(): ?array
    {
        return $this->validated('name') ? TermEnrollmentService::previousSchool($this->validated()) : null;
    }

    /** @return array<array{course_id: int, title: string, grade: string, units: float}> */
    public function credits(): array
    {
        return array_map(fn (array $row) => [
            'course_id' => $this->courses()[$row['course_uuid']], 'title' => $row['title'], 'grade' => $row['grade'], 'units' => (float) $row['units'],
        ], $this->validated('credits') ?? []);
    }

    private function checkYears(string $attribute, mixed $value, Closure $fail): void
    {
        [$from, $to] = array_map(intval(...), explode('-', $value));
        if ($to !== $from + 1 || $from < 1900 || $from > TermEnrollmentService::today()->year) {
            $fail('Enter a school year like 2025-2026.');
        }
    }

    /** @return Collection<string, int> */
    private function courses(): Collection
    {
        return $this->courses ??= Course::whereHas('programs', fn ($program) => $program->whereKey($this->route('enrollment')->program_id))->pluck('id', 'uuid');
    }
}

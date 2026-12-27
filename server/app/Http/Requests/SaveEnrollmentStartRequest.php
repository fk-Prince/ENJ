<?php

namespace App\Http\Requests;

use App\Enums\StudentType;
use App\Guard\TermEnrollmentGuard;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Step 1 of an enrollment: who, where, what and when. What fits together is up to TermEnrollmentService. */
class SaveEnrollmentStartRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->route('enrollment')) {
            TermEnrollmentGuard::requireChange($this->user(), $this->route('enrollment'));
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'student_type' => ['required', Rule::enum(StudentType::class)],
            'school_uuid' => ['nullable', 'uuid'],
            'program_uuid' => ['required', 'uuid'],
            'year_level' => ['nullable', 'integer'],
            'term_uuid' => ['required', 'uuid'],
            'student_uuid' => $this->enum('student_type', StudentType::class)?->hasRecord() ?? true ? ['required', 'uuid'] : ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return ['student_uuid.prohibited' => 'Only an old student or returnee has a record here. Choose one of those first.'];
    }
}

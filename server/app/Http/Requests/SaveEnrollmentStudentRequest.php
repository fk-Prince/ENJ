<?php

namespace App\Http\Requests;

use App\Enums\StudentLevel;
use App\Guard\TermEnrollmentGuard;
use App\Rules\PhoneNumber;
use App\Service\PlaceService;
use App\Service\TermEnrollmentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** Step 2 of an enrollment: the student and their guardian. */
class SaveEnrollmentStudentRequest extends FormRequest
{
    private const ADULT = 18;

    public function authorize(): bool
    {
        TermEnrollmentGuard::requireChange($this->user(), $this->route('enrollment'));

        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        return self::rulesFor($this->all(), $this->route('enrollment')->loadMissing('program')->program->level);
    }

    /** Also for checking what is saved, when the enrollment is submitted. */
    public static function rulesFor(array $info, StudentLevel $level): array
    {
        $guardian = ['guardian_name', 'guardian_relationship', 'guardian_phone'];
        // Without a guardian all three are empty, with one all three are there.
        $theirs = fn (string $field) => self::isMinor($info['birth_date'] ?? null)
            ? ['required', 'string']
            : ['nullable', 'required_with:'.implode(',', array_diff($guardian, [$field])), 'string'];

        return [
            'first_name' => ['required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'suffix' => ['nullable', 'string', 'max:10'],
            'birth_date' => ['bail', 'required', 'date_format:Y-m-d', 'after:1900-01-01', 'before:'.TermEnrollmentService::today()->toDateString()],
            'sex' => ['required', Rule::in(['male', 'female'])],
            'address' => ['nullable', 'array'],
            ...Arr::prependKeysWith(app(PlaceService::class)->rules(['required'], Arr::get($info, 'address.province'), Arr::get($info, 'address.city')), 'address.'),
            'phone' => ['required', 'string', 'max:30', new PhoneNumber],
            'email' => ['nullable', 'email', 'max:255'],
            'lrn' => $level === StudentLevel::SeniorHigh ? ['nullable', 'string', 'digits:12'] : ['prohibited'],
            'guardian_name' => [...$theirs('guardian_name'), 'max:150'],
            'guardian_relationship' => [...$theirs('guardian_relationship'), 'max:50'],
            'guardian_phone' => [...$theirs('guardian_phone'), 'max:30', new PhoneNumber],
        ];
    }

    /** What to save. */
    public function info(): array
    {
        $data = $this->validated();

        return TermEnrollmentService::info([
            ...$data,
            'phone' => PhoneNumber::clean($data['phone']),
            'guardian_phone' => PhoneNumber::clean($data['guardian_phone'] ?? null),
        ]);
    }

    /** Younger than 18 today. A date that is wrong gets its own message. */
    private static function isMinor(mixed $birthDate): bool
    {
        return is_string($birthDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthDate) && $birthDate > TermEnrollmentService::today()->subYears(self::ADULT)->toDateString();
    }
}

<?php

namespace App\Http\Requests;

use App\Service\UserService;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;

/**
 * Checks one step of the form for staff, before the next one opens. Everything is checked again when it is saved. Files only then.
 * The role can come with every step, because it decides what the other fields may be.
 */
class CheckUserRequest extends SaveUserRequest
{
    public function rules(): array
    {
        $step = $this->input('step');
        $rules = parent::rules();

        return [
            'step' => ['required', Rule::in(array_keys(self::STEPS))],
            'role' => ['sometimes', ...$rules['role']],
            ...Arr::only($rules, is_string($step) ? self::STEPS[$step] ?? [] : []),
        ];
    }

    public function after(): array
    {
        return match ($this->input('step')) {
            'account' => [$this->checkLogin(...), $this->chooseSchools(...), $this->checkClasses(...)],
            default => [],
        };
    }

    private function checkClasses(Validator $validator): void
    {
        if (! $this->person() || $this->schoolIds() === null) {
            return;
        }
        try {
            app(UserService::class)->requireNoClassesOutside($this->person(), $this->schoolIds());
        } catch (ValidationException $problem) {
            $validator->errors()->merge($problem->errors());
        }
    }
}

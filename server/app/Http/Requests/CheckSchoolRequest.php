<?php

namespace App\Http\Requests;

use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** Checks one step of the form, before the next one opens. Everything is checked again when it is saved. Files only then. */
class CheckSchoolRequest extends SaveSchoolRequest
{
    public function rules(): array
    {
        $step = $this->input('step');

        return [
            'step' => ['required', Rule::in(array_keys(self::STEPS))],
            ...Arr::only(parent::rules(), is_string($step) ? self::STEPS[$step] ?? [] : []),
        ];
    }
}

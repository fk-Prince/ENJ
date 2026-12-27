<?php

namespace App\Http\Requests;

use App\Enums\SchoolLevel;
use App\Service\DocumentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/** A draft can be empty or wrong in every field. It is only checked for what can't be kept. */
class SaveSchoolDraftRequest extends FormRequest
{
    public function rules(): array
    {
        // An endless number can't be written as JSON.
        $short = fn (string $attribute, mixed $value, \Closure $fail) => is_scalar($value) && mb_strlen((string) $value) <= 255 && ! in_array($value, [INF, -INF], true)
            ? null : $fail('This is too long to save.');

        return [
            'step' => ['required', 'integer', 'between:1,5'],
            ...array_fill_keys($this->fields(), ['nullable', $short]),
            'levels' => ['nullable', 'array', 'list'],
            'levels.*' => [Rule::enum(SchoolLevel::class)],
            'uses_enj_logo' => ['sometimes', 'boolean'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            ...DocumentService::rules(),
            'documents.*.title' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** What to save: the fields of the form are together in one column. */
    public function draft(): array
    {
        $data = $this->validated();

        return [
            'step' => (int) $data['step'],
            'data' => [...Arr::only($data, $this->fields()), 'levels' => $data['levels'] ?? [], 'uses_enj_logo' => $this->boolean('uses_enj_logo')],
            ...Arr::only($data, ['logo', ...DocumentService::FIELDS]),
        ];
    }

    /** @return array<string> */
    private function fields(): array
    {
        // The name of the branch head is only there to show it again.
        return ['head_name', ...array_diff(Arr::flatten(SaveSchoolRequest::STEPS), ['levels', 'levels.*', 'uses_enj_logo'])];
    }
}

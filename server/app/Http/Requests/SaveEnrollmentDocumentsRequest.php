<?php

namespace App\Http\Requests;

use App\Guard\TermEnrollmentGuard;
use App\Service\DocumentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

/** Step 5 of an enrollment. Also after it was submitted, because some papers come later. */
class SaveEnrollmentDocumentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        TermEnrollmentGuard::requireManage($this->user(), $this->route('enrollment'));

        return true;
    }

    public function rules(): array
    {
        return [
            ...Arr::except(DocumentService::rules(), 'documents.*.expires_on'),
            // Left out: it stays as it is. Empty: nothing follows anymore.
            'to_follow' => ['sometimes', 'nullable', 'array', 'list', 'max:20'],
            'to_follow.*.title' => ['required', 'string', 'max:100', 'distinct:ignore_case'],
            'to_follow.*.due_on' => ['required', 'date_format:Y-m-d'],
        ];
    }
}

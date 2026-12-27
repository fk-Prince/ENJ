<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Someone who was a student here before, to choose for a new enrollment. */
class StudentRecordResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            ...$this->student->only(['student_number', 'level', 'year_level']),
            'school' => $this->student->school->only(['uuid', 'name', 'code']),
            'is_active' => $this->is_active,
            'program' => $this->lastEnrollment?->program->only(['uuid', 'name']),
            'last_term' => $this->lastEnrollment?->term->name,
        ];
    }
}

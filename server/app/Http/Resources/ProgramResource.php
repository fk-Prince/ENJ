<?php

namespace App\Http\Resources;

use App\Models\Program;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Program */
class ProgramResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->only(['uuid', 'name', 'code', 'level', 'years', 'max_units', 'description', 'is_active']),
            'enrollment_fee' => $this->enrollment_fee === null ? null : (float) $this->enrollment_fee,
            'miscellaneous_fee' => $this->miscellaneous_fee === null ? null : (float) $this->miscellaneous_fee,
            'prices' => $this->prices(),
            'exams_per_term' => $this->exams_per_term,
            'courses_count' => $this->whenCounted('courses'),
            'courses' => CourseResource::collection($this->whenLoaded('courses')),
        ];
    }
}

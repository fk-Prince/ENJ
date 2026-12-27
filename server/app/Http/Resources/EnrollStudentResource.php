<?php

namespace App\Http\Resources;

use App\Contracts\ImageStorage;
use App\Models\CourseClass;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A student on the Enrollment page, with their classes in the chosen term. */
class EnrollStudentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'initials' => $this->initials,
            'photo_url' => app(ImageStorage::class)->url($this->photo_path),
            'detail' => $this->detail(),
            'student_number' => $this->student->student_number,
            'school' => $this->student->school->only(['uuid', 'name', 'code']),
            'classes' => $this->classes->map(fn (CourseClass $class) => [
                ...$class->only(['uuid', 'code']), 'course' => $class->course->only(['uuid', 'title', 'code']),
            ])->all(),
        ];
    }
}

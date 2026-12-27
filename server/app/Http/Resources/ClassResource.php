<?php

namespace App\Http\Resources;

use App\Enums\UserRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClassResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'code' => $this->code,
            'course' => $this->whenLoaded('course', fn () => [...CourseResource::brief($this->course), ...$this->course->only(['code', 'units'])]),
            // Null until an admin chooses one.
            'teacher' => $this->teacher ? ['uuid' => $this->teacher->uuid, 'name' => $this->teacher->name] : null,
            'term' => $this->term->only(['uuid', 'name', 'is_open']),
            'school' => $this->unless($request->user()->hasRole(UserRole::Student, UserRole::Parent), fn () => $this->whenLoaded('school', fn () => $this->school->only(['uuid', 'name', 'code']))),
            'schedules' => $this->whenLoaded('schedules', fn () => $this->schedules->map->time()),
            // Null: no maximum.
            'max_students' => $this->max_students,
            'students_count' => $this->whenCounted('students'),
            'can_work' => $this->whenHas('can_work'),
            'progress' => $this->whenHas('progress'),
        ];
    }
}

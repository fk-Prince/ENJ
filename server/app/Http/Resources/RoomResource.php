<?php

namespace App\Http\Resources;

use App\Models\ClassSchedule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoomResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->only(['uuid', 'name', 'floor', 'rows_count', 'columns_count', 'chairs', 'is_active']),
            'school' => $this->school->only(['uuid', 'name', 'code']),
            // Of the term that was asked for, see RoomService.
            'times' => $this->schedules->map(fn (ClassSchedule $time) => [
                ...$time->only(['day', 'starts_at', 'ends_at']),
                'class' => $time->courseClass->only(['uuid', 'code']),
                'course' => $time->courseClass->course->only(['uuid', 'code', 'title']),
                'teacher' => $time->courseClass->teacher?->name,
            ]),
        ];
    }
}

<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AwardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'title' => $this->title,
            'description' => $this->description,
            'student' => ['uuid' => $this->student->uuid, 'name' => $this->student->name],
            'course' => $this->course ? CourseResource::brief($this->course) : null,
            'created_at' => $this->created_at,
        ];
    }
}

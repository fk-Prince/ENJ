<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Nobody gets to see who opened it, also not teachers and admins. */
class CourseViewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'activity' => $this->activity ? ['uuid' => $this->activity->uuid, 'title' => $this->activity->title, 'lesson_uuid' => $this->activity->lesson->uuid] : null,
            'viewed_at' => $this->viewed_at,
        ];
    }
}

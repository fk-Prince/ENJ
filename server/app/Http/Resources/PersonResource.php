<?php

namespace App\Http\Resources;

use App\Contracts\ImageStorage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** What other users may see about someone: no email, numbers or log in details. */
class PersonResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'initials' => $this->initials,
            'photo_url' => app(ImageStorage::class)->url($this->photo_path),
            'detail' => $this->resource->relationLoaded('pivot') && isset($this->pivot->relationship) && ! $this->student
                ? ucfirst($this->pivot->relationship)
                : $this->detail(),
            'courses' => $this->sharedCourses(),
        ];
    }

    private function sharedCourses(): array
    {
        $courses = match (true) {
            $this->resource->relationLoaded('taughtCourses') => $this->taughtCourses,
            $this->resource->relationLoaded('courses') => $this->courses,
            default => collect(),
        };

        return $courses->map(fn ($course) => CourseResource::brief($course))->all();
    }
}

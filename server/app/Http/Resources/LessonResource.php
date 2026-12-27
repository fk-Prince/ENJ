<?php

namespace App\Http\Resources;

use App\Contracts\ImageStorage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LessonResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'title' => $this->title,
            'cover_url' => app(ImageStorage::class)->url($this->cover_path),
            'position' => $this->position,
            // For students.
            'parts_total' => $this->whenHas('parts_total'),
            'parts_done' => $this->whenHas('parts_done'),
        ];
    }
}

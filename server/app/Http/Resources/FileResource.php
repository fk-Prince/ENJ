<?php

namespace App\Http\Resources;

use App\Guard\FileGuard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

class FileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'size_bytes' => $this->size_bytes,
            'mime_type' => $this->mime_type,
            'added_at' => $this->whenHas('added_at', fn ($date) => Carbon::parse($date, 'UTC'), $this->created_at),
            'in_locker' => $this->whenHas('in_locker'),
            'can_edit' => $this->when($this->resource->relationLoaded('shared') && $this->shared !== null, fn () => FileGuard::canUnshare($request->user(), $this->resource)),
            'course' => $this->when($this->resource->relationLoaded('shared'), function () {
                $course = $this->shared?->course ?? ($this->submission ?? $this->submissionVersion?->submission)?->activity->course;

                return $course ? CourseResource::brief($course) : null;
            }),
        ];
    }
}

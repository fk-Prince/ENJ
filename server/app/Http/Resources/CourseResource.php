<?php

namespace App\Http\Resources;

use App\Contracts\ImageStorage;
use App\Enums\UserRole;
use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CourseResource extends JsonResource
{
    /** Just enough to show a course as a link with a picture. */
    public static function brief(Course $course): array
    {
        return [
            'uuid' => $course->uuid,
            'title' => $course->title,
            'cover_url' => app(ImageStorage::class)->url($course->cover_path),
        ];
    }

    public function toArray(Request $request): array
    {
        return [
            ...self::brief($this->resource),
            'code' => $this->code,
            'units' => $this->units,
            'is_active' => $this->is_active,
            'description' => $this->description,
            // These two are only for admins.
            'prerequisites' => $this->whenLoaded('prerequisites', fn () => $this->prerequisites->map->only(['uuid', 'code', 'title'])),
            'programs' => $this->whenLoaded('programs', fn () => $this->programs->map->only(['uuid', 'name', 'code'])),
            // The ones this person sees: students get their own class.
            'classes' => $this->whenLoaded('classes', fn () => ClassResource::collection($this->classes)->resolve($request)),
            $this->mergeWhen($request->user()->hasRole(UserRole::Student) && $this->resource->relationLoaded('lessons'), fn () => $this->progress()),
        ];
    }

    private function progress(): array
    {
        $next = $this->lessons->firstWhere('is_finished', false);
        $due = $this->activities->first();

        return [
            'lessons_total' => $this->lessons->count(),
            'lessons_done' => $this->lessons->where('is_finished', true)->count(),
            'is_completed' => $this->lessons->isNotEmpty() && ! $next,
            'next_lesson' => $next ? ['uuid' => $next->uuid, 'title' => $next->title] : null,
            'next_activity' => $due ? ['uuid' => $due->uuid, 'title' => $due->title, 'due_at' => $due->due_at] : null,
        ];
    }
}

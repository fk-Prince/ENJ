<?php

namespace App\Http\Resources;

use App\Guard\SchoolGuard;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GroupResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'school' => $this->whenLoaded('school', fn () => $this->school?->only(['uuid', 'name', 'code'])),
            'can_edit' => $this->when($request->user()->isOffice(), fn () => SchoolGuard::covers($request->user(), $this->school_id)),
            'members_count' => $this->whenCounted('members'),
            'members' => PersonResource::collection($this->whenLoaded('members')),
        ];
    }
}

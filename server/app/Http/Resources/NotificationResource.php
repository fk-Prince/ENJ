<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->resource->only(['uuid', 'text', 'read_at', 'created_at']),
            'person' => $this->sender ? new PersonResource($this->sender) : null,
        ];
    }
}

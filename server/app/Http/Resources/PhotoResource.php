<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PhotoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'url' => route('photos.image', $this->resource),
            'caption' => $this->caption,
            'created_at' => $this->created_at,
        ];
    }
}

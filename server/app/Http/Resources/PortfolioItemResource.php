<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PortfolioItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'note' => $this->note,
            'file' => new FileResource($this->file),
            'created_at' => $this->created_at,
        ];
    }
}

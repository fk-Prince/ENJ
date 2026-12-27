<?php

namespace App\Http\Resources;

use App\Contracts\ImageStorage;
use App\Service\DocumentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SchoolDraftResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->only(['uuid', 'step', 'updated_at']),
            // Laravel leaves out its own "data" around an answer that has a field with that name.
            'form' => $this->data,
            'logo_url' => app(ImageStorage::class)->url($this->logo_path),
            'documents' => DocumentService::forList($this->documents),
        ];
    }
}

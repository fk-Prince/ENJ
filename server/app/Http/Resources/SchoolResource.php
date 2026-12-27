<?php

namespace App\Http\Resources;

use App\Contracts\ImageStorage;
use App\Enums\UserRole;
use App\Service\DocumentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SchoolResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->only([
                'uuid', 'name', 'code', 'status', 'uses_enj_logo', 'province', 'city', 'barangay', 'street', 'zip_code', 'latitude', 'longitude', 'phone', 'email',
                'floors_count', 'floor_area', 'rooms_count', 'capacity', 'personels_count', 'students_count', 'classes_count',
            ]),
            'levels' => $this->levels ?? [],
            'logo_url' => app(ImageStorage::class)->url($this->logo_path),
            $this->mergeWhen((bool) $request->user()?->hasRole(UserRole::SuperAdmin), fn () => [
                'head' => $this->head?->only(['uuid', 'name']),
                ...$this->only(['building', 'deped_school_id', 'permit_number']),
                'lease_ends_on' => $this->lease_ends_on?->toDateString(),
                'permit_expires_on' => $this->permit_expires_on?->toDateString(),
                'documents' => DocumentService::forList($this->documents),
            ]),
        ];
    }
}

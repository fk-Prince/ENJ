<?php

namespace App\Http\Resources;

use App\Enums\MediaKind;
use App\Models\File;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A file in a message or comment. The address is of that message or comment, which knows who may open it. */
class AttachmentResource extends JsonResource
{
    public function __construct(File $file, private string $url)
    {
        parent::__construct($file);
    }

    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            // A "file" can only be downloaded, the others are shown or played.
            'kind' => MediaKind::of($this->name) ?? 'file',
            'url' => $this->url,
            'size_bytes' => $this->size_bytes,
        ];
    }
}

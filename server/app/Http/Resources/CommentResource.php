<?php

namespace App\Http\Resources;

use App\Models\File;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'body' => $this->body,
            'author' => new PersonResource($this->author),
            'is_mine' => $this->author_id === $request->user()->id,
            // Not there right after writing or changing it, and then it is allowed.
            'can_change' => $this->whenHas('can_change', fn (bool $can) => $can, true),
            'created_at' => $this->created_at,
            'is_edited' => $this->updated_at->gt($this->created_at),
            'files' => $this->files->map(fn (File $file) => new AttachmentResource($file, route('comments.file', [$this->resource, $file])))->all(),
        ];
    }
}

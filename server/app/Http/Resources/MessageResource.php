<?php

namespace App\Http\Resources;

use App\Models\File;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isMine = $this->sender_id === $request->user()->id;

        return [
            'uuid' => $this->uuid,
            'subject' => $this->subject,
            'body' => $this->body,
            'files' => $this->files->map(fn (File $file) => new AttachmentResource($file, route('messages.file', [$this->resource, $file])))->all(),
            'is_mine' => $isMine,
            // The other person in it.
            'person' => new PersonResource($isMine ? $this->recipient : $this->sender),
            'read_at' => $this->read_at,
            'created_at' => $this->created_at,
        ];
    }
}

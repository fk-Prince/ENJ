<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A friendship or request, with the other person in it. */
class FriendshipResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isMine = $this->requester_id === $request->user()->id;

        return [
            'uuid' => $this->uuid,
            'person' => new PersonResource($isMine ? $this->addressee : $this->requester),
        ];
    }
}

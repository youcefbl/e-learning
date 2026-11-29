<?php

namespace App\Http\Resources\V1;

use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Message */
class MessageResource extends JsonResource
{
    public function toArray(?Request $request = null): array
    {
        $deleted = $this->trashed();

        return [
            'id' => $this->id,
            'conversation_id' => $this->conversation_id,
            'client_uuid' => $this->client_uuid,
            'body' => $deleted ? null : $this->body,
            'deleted' => $deleted,
            'edited' => $this->edited_at !== null,
            'attachment' => ! $deleted && $this->attachment_media_id ? ['id' => $this->attachment_media_id] : null,
            'user' => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name, 'avatar_url' => $this->user->avatarUrl(), 'role' => $this->user->getRoleNames()->first()] : null,
            'created_at' => $this->created_at->toIso8601ZuluString(),
        ];
    }
}

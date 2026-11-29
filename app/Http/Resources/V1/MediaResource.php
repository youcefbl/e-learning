<?php

namespace App\Http\Resources\V1;

use App\Models\Media;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Media */
class MediaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'name' => $this->original_name,
            'mime' => $this->mime,
            'size' => $this->size,
            'kind' => $this->kind,
            'status' => $this->status,
            // Images are public; private files are fetched through the lesson endpoints.
            'url' => $this->when($this->kind === 'image' && $this->isReady(), fn () => $this->url()),
        ];
    }
}

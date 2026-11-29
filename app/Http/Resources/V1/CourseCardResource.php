<?php

namespace App\Http\Resources\V1;

use App\Models\Course;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Course as shown on cards and lists.
 *
 * @mixin Course
 */
class CourseCardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->translate('title'),
            'summary' => $this->translate('summary'),
            'level' => $this->level->value,
            'language' => $this->language,
            'status' => $this->status->value,
            'cover_url' => $this->coverUrl(),
            'duration_seconds' => $this->duration_seconds,
            'lessons_count' => $this->lessons_count,
            'teacher' => $this->whenLoaded('owner', fn () => [
                'id' => $this->owner->id,
                'name' => $this->owner->name,
                'avatar_url' => $this->owner->avatarUrl(),
            ]),
            'published_at' => $this->published_at?->toIso8601String(),
        ];
    }
}

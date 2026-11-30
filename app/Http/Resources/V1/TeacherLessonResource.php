<?php

namespace App\Http\Resources\V1;

use App\Models\Lesson;
use App\Models\LessonResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Lesson */
class TeacherLessonResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'module_id' => $this->module_id,
            'title' => $this->title,
            'type' => $this->type->value,
            'body' => $this->body,
            'transcript' => $this->transcript,
            'duration_seconds' => $this->duration_seconds,
            'is_preview' => $this->is_preview,
            'pdf_view_only' => $this->pdf_view_only,
            'sort' => $this->sort,
            'video' => $this->video ? new MediaResource($this->video) : null,
            'pdf' => $this->pdf ? new MediaResource($this->pdf) : null,
            'resources' => $this->resources->map(fn (LessonResource $r) => [
                'id' => $r->id,
                'title' => $r->title,
                'media' => new MediaResource($r->media),
            ])->values(),
        ];
    }
}

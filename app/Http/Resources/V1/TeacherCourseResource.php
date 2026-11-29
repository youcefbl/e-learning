<?php

namespace App\Http\Resources\V1;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Everything the course builder needs, with all languages of translatable fields.
 *
 * @mixin Course
 */
class TeacherCourseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'summary' => $this->summary ?? (object) [],
            'description' => $this->description ?? (object) [],
            'outcomes' => $this->outcomes ?? (object) [],
            'level' => $this->level->value,
            'language' => $this->language,
            'status' => $this->status->value,
            'review_note' => $this->review_note,
            'cover' => $this->cover ? new MediaResource($this->cover) : null,
            'duration_seconds' => $this->duration_seconds,
            'lessons_count' => $this->lessons_count,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'modules' => $this->whenLoaded('modules', fn () => $this->modules->map(fn (Module $m) => [
                'id' => $m->id,
                'title' => $m->title,
                'sort' => $m->sort,
                'lessons' => $m->lessons->map(fn (Lesson $l) => (new TeacherLessonResource($l))->toArray($request))->values(),
            ])->values()),
        ];
    }
}

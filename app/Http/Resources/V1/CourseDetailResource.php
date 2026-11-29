<?php

namespace App\Http\Resources\V1;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use Illuminate\Http\Request;

/**
 * Public course page: description, outcomes, syllabus (titles and lengths only).
 *
 * @mixin Course
 */
class CourseDetailResource extends CourseCardResource
{
    public function toArray(Request $request): array
    {
        $locale = app()->getLocale();
        $outcomes = (array) ($this->outcomes ?? []);

        return parent::toArray($request) + [
            'description' => $this->translate('description'),
            'outcomes' => array_values(array_filter((array) ($outcomes[$locale] ?? $outcomes[$this->language] ?? collect($outcomes)->first() ?? []))),
            'teachers' => $this->teachers->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'avatar_url' => $t->avatarUrl()])->values(),
            'modules' => $this->modules->map(fn (Module $m) => [
                'id' => $m->id,
                'title' => $m->title,
                'lessons' => $m->lessons->map(fn (Lesson $l) => [
                    'id' => $l->id,
                    'title' => $l->title,
                    'type' => $l->type->value,
                    'duration_seconds' => $l->duration_seconds,
                    'is_preview' => $l->is_preview,
                ])->values(),
            ])->values(),
        ];
    }
}

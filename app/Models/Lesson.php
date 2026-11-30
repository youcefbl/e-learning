<?php

namespace App\Models;

use App\Enums\LessonType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['course_id', 'module_id', 'title', 'type', 'body', 'video_media_id', 'pdf_media_id', 'transcript', 'duration_seconds', 'is_preview', 'pdf_view_only', 'sort'])]
class Lesson extends Model
{
    protected $attributes = [
        'type' => 'text',
        'body' => null,
        'video_media_id' => null,
        'pdf_media_id' => null,
        'transcript' => null,
        'duration_seconds' => 0,
        'is_preview' => false,
        'pdf_view_only' => false,
    ];

    protected function casts(): array
    {
        return ['type' => LessonType::class, 'is_preview' => 'boolean', 'pdf_view_only' => 'boolean'];
    }

    protected static function booted(): void
    {
        // By id: the lesson may come from a collection (no lazy loading allowed).
        $refresh = fn (Lesson $lesson) => Course::refreshTotalsFor($lesson->course_id);
        static::saved($refresh);
        static::deleted($refresh);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(Module::class);
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'video_media_id');
    }

    public function pdf(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'pdf_media_id');
    }

    public function resources(): HasMany
    {
        return $this->hasMany(LessonResource::class)->orderBy('sort')->orderBy('id');
    }
}

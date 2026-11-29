<?php

namespace App\Models;

use App\Enums\CourseLevel;
use App\Enums\CourseStatus;
use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['slug', 'title', 'summary', 'description', 'outcomes', 'level', 'language', 'status', 'owner_id', 'cover_media_id', 'review_note'])]
class Course extends Model
{
    use HasTranslations, LogsActivity, SoftDeletes;

    protected $attributes = [
        'status' => 'draft',
        'level' => 'beginner',
        'language' => 'ar',
        'summary' => null,
        'description' => null,
        'outcomes' => null,
        'cover_media_id' => null,
        'review_note' => null,
        'submitted_at' => null,
        'published_at' => null,
        'duration_seconds' => 0,
        'lessons_count' => 0,
    ];

    protected function casts(): array
    {
        return [
            'title' => 'array',
            'summary' => 'array',
            'description' => 'array',
            'outcomes' => 'array',
            'status' => CourseStatus::class,
            'level' => CourseLevel::class,
            'submitted_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Course $course) {
            $course->slug ??= static::uniqueSlug($course->translate('title', $course->language) ?? 'course');
        });
    }

    public static function uniqueSlug(string $title): string
    {
        $base = Str::slug(Str::limit($title, 80, '')) ?: 'course';
        $slug = $base;
        $i = 2;
        while (static::withTrashed()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }

    protected function fallbackLocale(): ?string
    {
        return $this->language;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** Teachers who can edit the course (the owner is always one of them). */
    public function teachers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'course_teacher');
    }

    public function cover(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'cover_media_id');
    }

    public function modules(): HasMany
    {
        return $this->hasMany(Module::class)->orderBy('sort')->orderBy('id');
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(Lesson::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('status', CourseStatus::Published);
    }

    public function isPublished(): bool
    {
        return $this->status === CourseStatus::Published;
    }

    public function isEditableBy(User $user): bool
    {
        return $user->can('courses.manage_all')
            || $this->owner_id === $user->id
            || $this->teachers()->whereKey($user->id)->exists();
    }

    public function coverUrl(): ?string
    {
        return $this->cover?->isReady() ? $this->cover->url() : null;
    }

    /** Cached totals shown on course cards. */
    public function refreshTotals(): void
    {
        static::refreshTotalsFor($this->id);
        $this->refresh();
    }

    public static function refreshTotalsFor(int $courseId): void
    {
        static::withTrashed()->whereKey($courseId)->update([
            'lessons_count' => Lesson::query()->where('course_id', $courseId)->count(),
            'duration_seconds' => (int) Lesson::query()->where('course_id', $courseId)->sum('duration_seconds'),
        ]);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['title', 'status', 'level', 'language', 'owner_id'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}

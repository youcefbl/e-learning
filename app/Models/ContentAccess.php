<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A lesson, video, PDF or file a student opened (security plan S3). Kept 12 months. */
#[Fillable(['user_id', 'sign_in_id', 'course_id', 'lesson_id', 'media_id', 'kind', 'ip', 'created_at'])]
class ContentAccess extends Model
{
    use Prunable;

    public const UPDATED_AT = null;

    protected $table = 'content_access';

    public const LESSON = 'lesson';

    public const VIDEO = 'video';

    public const PDF = 'pdf';

    public const DOWNLOAD = 'download';

    public const LIMIT = 'limit'; // a request refused by a limit

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subYear());
    }
}

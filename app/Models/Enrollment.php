<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'course_id', 'class_group_id', 'source', 'status', 'enrolled_by', 'last_lesson_id', 'progress_percent', 'last_activity_at', 'completed_at', 'grant_reason'])]
class Enrollment extends Model
{
    public const SOURCE_SUBSCRIPTION = 'subscription';

    public const SOURCE_STAFF = 'staff';

    protected $attributes = [
        'source' => self::SOURCE_SUBSCRIPTION,
        'status' => 'active',
        'class_group_id' => null,
        'enrolled_by' => null,
        'grant_reason' => null,
        'last_lesson_id' => null,
        'progress_percent' => 0,
        'last_activity_at' => null,
        'completed_at' => null,
    ];

    protected function casts(): array
    {
        return ['last_activity_at' => 'datetime', 'completed_at' => 'datetime', 'progress_percent' => 'integer'];
    }

    /** Staff member who added the student (office enrollment). */
    public function enrolledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enrolled_by')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ClassGroup::class, 'class_group_id');
    }

    public function lastLesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class, 'last_lesson_id');
    }

    public function isActive(): bool
    {
        return $this->status !== 'cancelled';
    }
}

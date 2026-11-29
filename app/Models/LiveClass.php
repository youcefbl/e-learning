<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A scheduled live class. Stored status is about the meeting link (pending_link,
 * scheduled, cancelled, failed); what students see (upcoming, open to join, live,
 * ended) is derived from the time with state().
 */
#[Fillable(['course_id', 'class_group_id', 'teacher_id', 'hosting_account_id', 'provider', 'title', 'description', 'starts_at', 'duration_minutes', 'status', 'provider_meeting_id', 'join_url', 'host_url', 'passcode', 'sync_state', 'last_error', 'sync_attempts', 'revision', 'provider_create_started_at', 'cancel_reason', 'attendance_synced_at'])]
#[Hidden(['host_url'])]
class LiveClass extends Model
{
    public const PENDING_LINK = 'pending_link';

    public const SCHEDULED = 'scheduled';

    public const CANCELLED = 'cancelled';

    public const FAILED = 'failed';

    protected $attributes = [
        'status' => self::PENDING_LINK,
        'sync_state' => 'pending',
        'sync_attempts' => 0,
        'revision' => 0,
        'provider_create_started_at' => null,
        'description' => null,
        'provider_meeting_id' => null,
        'join_url' => null,
        'host_url' => null,
        'passcode' => null,
        'last_error' => null,
        'cancel_reason' => null,
        'attendance_synced_at' => null,
        'hosting_account_id' => null,
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'attendance_synced_at' => 'datetime',
            'host_url' => 'encrypted',
            'duration_minutes' => 'integer',
            'revision' => 'integer',
            'provider_create_started_at' => 'datetime',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ClassGroup::class, 'class_group_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(HostingAccount::class, 'hosting_account_id');
    }

    public function attendance(): HasMany
    {
        return $this->hasMany(LiveAttendance::class);
    }

    public function endsAt(): CarbonInterface
    {
        return $this->starts_at->addMinutes($this->duration_minutes);
    }

    /** When the join button opens. */
    public function opensAt(): CarbonInterface
    {
        return $this->starts_at->subMinutes((int) setting('live.join_open_minutes_before', 15));
    }

    /**
     * What the class looks like right now:
     * pending_link | upcoming | open (join allowed) | live | ended | cancelled | failed.
     */
    public function state(?CarbonInterface $now = null): string
    {
        $now ??= now();

        return match (true) {
            $this->status === self::CANCELLED => 'cancelled',
            $this->status === self::FAILED => 'failed',
            $now->gte($this->endsAt()->addMinutes(15)) || ($this->status === self::SCHEDULED && $now->gte($this->endsAt())) => 'ended',
            $this->status === self::PENDING_LINK => 'pending_link',
            $now->gte($this->starts_at) => 'live',
            $now->gte($this->opensAt()) => 'open',
            default => 'upcoming',
        };
    }

    public function canJoinNow(?CarbonInterface $now = null): bool
    {
        $now ??= now();

        return $this->status === self::SCHEDULED && $this->join_url
            && $now->gte($this->opensAt()) && $now->lt($this->endsAt()->addMinutes(15));
    }

    public function scopeUpcoming(Builder $query): void
    {
        $query->whereNotIn('status', [self::CANCELLED])
            ->whereRaw("starts_at + (duration_minutes || ' minutes')::interval > ?", [now()]);
    }
}

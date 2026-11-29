<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Access lasts until paid_until (inclusive, school time zone), also after cancelling.
 */
#[Fillable(['user_id', 'plan_id', 'status', 'paid_until', 'cancelled_at', 'created_by', 'note'])]
class Subscription extends Model
{
    use LogsActivity;

    public const PENDING = 'pending';

    public const ACTIVE = 'active';

    public const EXPIRED = 'expired';

    public const CANCELLED = 'cancelled';

    protected $attributes = ['status' => self::PENDING, 'paid_until' => null, 'cancelled_at' => null, 'note' => null, 'created_by' => null];

    protected function casts(): array
    {
        return ['paid_until' => 'date', 'cancelled_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('period_end');
    }

    /** Gives access today: paid period not over (cancelled subscriptions keep their paid time). */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereIn('status', [self::ACTIVE, self::CANCELLED])
            ->whereDate('paid_until', '>=', today(config('taalim.default_timezone'))->toDateString());
    }

    public function isCurrent(): bool
    {
        return in_array($this->status, [self::ACTIVE, self::CANCELLED], true)
            && $this->paid_until !== null
            && $this->paid_until->gte(today(config('taalim.default_timezone')));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'paid_until', 'plan_id'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}

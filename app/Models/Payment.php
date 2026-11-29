<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['subscription_id', 'user_id', 'amount', 'method', 'gateway', 'reference', 'receipt_media_id', 'period_start', 'period_end', 'recorded_by', 'refunded_at', 'refund_reason', 'idempotency_key'])]
class Payment extends Model
{
    use LogsActivity;

    public const METHODS = ['cash', 'transfer', 'other'];

    protected $attributes = ['gateway' => 'manual', 'reference' => null, 'receipt_media_id' => null, 'refunded_at' => null, 'refund_reason' => null, 'idempotency_key' => null];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'refunded_at' => 'datetime', 'amount' => 'integer'];
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'receipt_media_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['amount', 'method', 'period_start', 'period_end', 'refunded_at'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

#[Fillable(['subscription_id', 'user_id', 'amount', 'paid_on', 'method', 'gateway', 'reference', 'receipt_media_id', 'period_start', 'period_end', 'recorded_by', 'refunded_at', 'refund_reason', 'refunded_by', 'idempotency_key', 'receipt_code'])]
class Payment extends Model
{
    use LogsActivity;

    public const METHODS = ['cash', 'transfer', 'other'];

    protected $attributes = ['gateway' => 'manual', 'reference' => null, 'receipt_media_id' => null, 'refunded_at' => null, 'refund_reason' => null, 'refunded_by' => null, 'idempotency_key' => null, 'receipt_code' => null];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'period_start' => 'date', 'period_end' => 'date', 'refunded_at' => 'datetime', 'amount' => 'integer'];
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

    public function refunder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }

    /** "2026-000123": the year it was recorded and the payment's number. Printed on the receipt. */
    public function receiptNumber(): string
    {
        return $this->created_at->setTimezone(config('taalim.default_timezone'))->format('Y').'-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    /** The receipt's public check page (security plan S4): anyone can see whether it is real. */
    public function receiptUrl(): ?string
    {
        return $this->receipt_code ? url('/receipts/'.$this->receipt_code) : null;
    }

    public static function newReceiptCode(): string
    {
        return Str::lower(Str::random(12));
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

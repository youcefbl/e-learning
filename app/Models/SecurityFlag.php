<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** "Account to check": a rule noticed unusual use (security plan S3). The office reviews it. */
#[Fillable(['user_id', 'rule', 'details', 'status', 'reviewed_by', 'reviewed_at', 'note'])]
class SecurityFlag extends Model
{
    public const OPEN = 'open';

    public const DISMISSED = 'dismissed';

    public const RESOLVED = 'resolved';

    // Rules.
    public const LIMIT_REACHED = 'limit_reached';     // hit a per-account content limit

    public const FAST_VIEWING = 'fast_viewing';       // opened more video than anyone can watch

    public const MANY_NETWORKS = 'many_networks';     // used from many networks in a day

    public const DEVICE_LIMIT = 'device_limit';       // kept trying new devices past the limit

    protected $attributes = ['status' => self::OPEN, 'details' => null, 'reviewed_by' => null, 'reviewed_at' => null, 'note' => null];

    protected function casts(): array
    {
        return ['details' => 'array', 'reviewed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function scopeOpen(Builder $query): void
    {
        $query->where('status', self::OPEN);
    }
}

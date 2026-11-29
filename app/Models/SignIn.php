<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One sign-in: a website session (kind "web") or an app token (kind "app"). Ended sign-ins
 * are kept a year, for the device limit and as evidence when an account is shared.
 */
#[Fillable([
    'user_id', 'kind', 'personal_access_token_id', 'device_key', 'name', 'platform', 'app_version',
    'push_token', 'locale', 'ip', 'user_agent', 'remember', 'last_seen_at', 'ended_at', 'end_reason',
])]
#[Hidden(['push_token', 'device_key'])]
class SignIn extends Model
{
    use Prunable;

    public const WEB = 'web';

    public const APP = 'app';

    // Why a sign-in ended. "replaced" and "secured" are shown to the person signed out.
    public const REPLACED = 'replaced';        // the account signed in on another device

    public const SIGNED_OUT = 'signed_out';    // the person signed out here

    public const REVOKED = 'revoked';          // signed out from another device or by the office

    public const SECURED = 'secured';          // "This wasn't me", or the office signed out everywhere

    public const PASSWORD_RESET = 'password_reset';

    public const EXPIRED = 'expired';          // website session idle longer than its lifetime

    protected $attributes = [
        'platform' => 'web', 'remember' => false, 'personal_access_token_id' => null, 'name' => null,
        'app_version' => null, 'push_token' => null, 'locale' => null, 'ip' => null, 'user_agent' => null,
        'last_seen_at' => null, 'ended_at' => null, 'end_reason' => null,
    ];

    protected function casts(): array
    {
        return ['remember' => 'boolean', 'last_seen_at' => 'datetime', 'ended_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->ended_at === null;
    }

    public function scopeActive(Builder $query): void
    {
        $query->whereNull('ended_at');
    }

    public function prunable(): Builder
    {
        return static::query()->whereNotNull('ended_at')->where('ended_at', '<', now()->subYear());
    }
}

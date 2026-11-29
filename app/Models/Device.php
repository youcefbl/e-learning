<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A phone or browser that signed in with a token. Push tokens are stored for later. */
#[Fillable(['user_id', 'personal_access_token_id', 'name', 'platform', 'app_version', 'push_token', 'locale', 'last_used_at'])]
#[Hidden(['push_token'])]
class Device extends Model
{
    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

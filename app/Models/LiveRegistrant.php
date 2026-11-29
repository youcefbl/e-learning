<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student's own link to a live class (Zoom registrant). */
#[Fillable(['live_class_id', 'user_id', 'provider_meeting_id', 'provider_registrant_id', 'join_url'])]
#[Hidden(['join_url'])]
class LiveRegistrant extends Model
{
    protected function casts(): array
    {
        return ['join_url' => 'encrypted'];
    }

    public function liveClass(): BelongsTo
    {
        return $this->belongsTo(LiveClass::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

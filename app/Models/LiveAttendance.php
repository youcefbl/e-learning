<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['live_class_id', 'user_id', 'name', 'email', 'joined_at', 'left_at', 'duration_seconds', 'source', 'matched_manually'])]
class LiveAttendance extends Model
{
    protected $table = 'live_attendance';

    protected function casts(): array
    {
        return ['joined_at' => 'datetime', 'left_at' => 'datetime', 'matched_manually' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

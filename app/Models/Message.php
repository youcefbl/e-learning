<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['conversation_id', 'user_id', 'client_uuid', 'body', 'attachment_media_id', 'edited_at', 'deleted_by'])]
class Message extends Model
{
    use SoftDeletes;

    protected $attributes = ['attachment_media_id' => null, 'edited_at' => null, 'deleted_by' => null];

    protected function casts(): array
    {
        return ['edited_at' => 'datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'attachment_media_id');
    }
}

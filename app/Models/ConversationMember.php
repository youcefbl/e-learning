<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['conversation_id', 'user_id', 'last_read_message_id', 'muted'])]
class ConversationMember extends Model
{
    protected $attributes = ['last_read_message_id' => 0, 'muted' => false];

    protected function casts(): array
    {
        return ['muted' => 'boolean', 'last_read_message_id' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}

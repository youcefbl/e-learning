<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['type', 'class_group_id', 'student_id', 'status', 'last_message_id', 'last_message_at'])]
class Conversation extends Model
{
    public const GROUP = 'group';

    public const SUPPORT = 'support';

    protected $attributes = ['status' => 'open', 'last_message_id' => null, 'last_message_at' => null, 'class_group_id' => null, 'student_id' => null];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ClassGroup::class, 'class_group_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(ConversationMember::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function lastMessage(): BelongsTo
    {
        return $this->belongsTo(Message::class, 'last_message_id');
    }
}

<?php

use App\Models\Conversation;
use App\Services\Messaging\Messaging;
use Illuminate\Support\Facades\Broadcast;

// Private notifications for one user (badges, new notifications).
Broadcast::channel('App.Models.User.{id}', fn ($user, $id) => (int) $user->id === (int) $id);

// One conversation, for office moderators only (they follow any group or support thread).
// Members get messages on their own channel above, decided at send time (Messaging::recipientIds),
// so leaving a group ends delivery at once, even on an open connection.
Broadcast::channel('conversation.{id}', function ($user, $id) {
    $conversation = Conversation::query()->find($id);

    return $user->hasVerifiedEmail() && $conversation && app(Messaging::class)->canAccess($user, $conversation)
        && $user->can($conversation->type === Conversation::SUPPORT ? 'support.reply' : 'groups.manage');
});

// All support threads, for staff answering them.
Broadcast::channel('support.inbox', fn ($user) => $user->hasVerifiedEmail() && $user->can('support.reply'));

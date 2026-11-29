<?php

use App\Models\Conversation;
use App\Services\Messaging\Messaging;
use Illuminate\Support\Facades\Broadcast;

// Private notifications for one user (badges, new notifications).
Broadcast::channel('App.Models.User.{id}', fn ($user, $id) => (int) $user->id === (int) $id);

// One conversation (class chat or support thread).
Broadcast::channel('conversation.{id}', function ($user, $id) {
    $conversation = Conversation::query()->find($id);

    // Same rule as reading the conversation through the API (verified.api + canAccess).
    return $user->hasVerifiedEmail() && $conversation && app(Messaging::class)->canAccess($user, $conversation);
});

// All support threads, for staff answering them.
Broadcast::channel('support.inbox', fn ($user) => $user->hasVerifiedEmail() && $user->can('support.reply'));

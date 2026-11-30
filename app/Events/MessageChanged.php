<?php

namespace App\Events;

use App\Http\Resources\V1\MessageResource;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Messaging\Messaging;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A message was edited or deleted. */
class MessageChanged implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Message $message, public string $change) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        $conversation = Conversation::query()->find($this->message->conversation_id);

        return $conversation ? Messaging::channelsFor($conversation) : [];
    }

    public function broadcastAs(): string
    {
        return 'message.changed';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['change' => $this->change, 'message' => (new MessageResource($this->message))->toArray()];
    }
}

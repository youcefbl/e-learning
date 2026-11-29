<?php

namespace App\Events;

use App\Http\Resources\V1\MessageResource;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageSent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public Message $message) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        $channels = [new PrivateChannel("conversation.{$this->message->conversation_id}")];
        // Staff watch all support threads from the inbox.
        if ($this->message->conversation()->value('type') === Conversation::SUPPORT) {
            $channels[] = new PrivateChannel('support.inbox');
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['message' => (new MessageResource($this->message))->toArray()];
    }
}

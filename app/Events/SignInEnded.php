<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A sign-in of this user ended. Open apps re-check their own sign-in (GET /auth/session)
 * and leave with the reason, instead of failing on their next request.
 */
class SignInEnded implements ShouldBroadcast
{
    use Dispatchable;

    public function __construct(public int $userId, public int $signInId, public string $reason) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('App.Models.User.'.$this->userId);
    }

    public function broadcastAs(): string
    {
        return 'sign-in.ended';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['sign_in_id' => $this->signInId, 'reason' => $this->reason];
    }
}

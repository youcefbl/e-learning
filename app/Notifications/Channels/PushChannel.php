<?php

namespace App\Notifications\Channels;

use App\Models\SignIn;
use App\Services\Push\PushSender;
use Illuminate\Notifications\Notification;

/**
 * Notification channel "push": sends toPush() to every device of the user that
 * reported a push token (PUT /api/v1/auth/devices/current).
 */
class PushChannel
{
    public function __construct(protected PushSender $sender) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! method_exists($notification, 'toPush')) {
            return;
        }
        $devices = SignIn::query()->active()->where('user_id', $notifiable->getKey())->whereNotNull('push_token')->get();
        if ($devices->isEmpty()) {
            return;
        }

        ['title' => $title, 'body' => $body, 'data' => $data] = $notification->toPush($notifiable) + ['data' => []];
        foreach ($devices as $device) {
            rescue(fn () => $this->sender->send($device->push_token, $device->platform, $title, $body, $data), report: true);
        }
    }
}

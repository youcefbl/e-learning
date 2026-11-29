<?php

namespace App\Services\Push;

/**
 * Sends a push notification to one device. v1 uses LogPushSender (writes to the
 * log); when the mobile apps ship, add an FCM sender (Android and iOS through
 * Firebase) and bind it in AppServiceProvider.
 */
interface PushSender
{
    /** @param  array<string, string>  $data  deep-link data, e.g. ['url' => '/app/live/12'] */
    public function send(string $token, string $platform, string $title, string $body, array $data = []): void;
}

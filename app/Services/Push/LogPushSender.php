<?php

namespace App\Services\Push;

use Illuminate\Support\Facades\Log;

class LogPushSender implements PushSender
{
    public function send(string $token, string $platform, string $title, string $body, array $data = []): void
    {
        Log::info('push', ['platform' => $platform, 'token' => substr($token, 0, 12).'…', 'title' => $title, 'body' => $body, 'data' => $data]);
    }
}

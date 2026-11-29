<?php

namespace App\Services\Live;

use App\Services\Live\Providers\FakeProvider;
use App\Services\Live\Providers\GoogleMeetProvider;
use App\Services\Live\Providers\ZoomProvider;
use InvalidArgumentException;

class Providers
{
    public function for(string $key): MeetingProvider
    {
        return match ($key) {
            'zoom' => app(ZoomProvider::class),
            'google' => app(GoogleMeetProvider::class),
            'fake' => app(FakeProvider::class),
            default => throw new InvalidArgumentException("Unknown meeting provider [{$key}]"),
        };
    }
}

<?php

namespace App\Jobs;

use App\Models\LiveClass;
use App\Services\Live\Providers;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DeleteMeeting implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public int $liveClassId) {}

    public function handle(Providers $providers): void
    {
        $class = LiveClass::query()->with('account')->find($this->liveClassId);
        if (! $class?->provider_meeting_id || ! $class->account) {
            return;
        }
        $providers->for($class->provider)->delete($class->account, $class);
    }
}

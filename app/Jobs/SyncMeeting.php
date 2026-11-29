<?php

namespace App\Jobs;

use App\Models\LiveClass;
use App\Notifications\LiveClassSyncFailed;
use App\Services\Live\MeetingProviderException;
use App\Services\Live\Providers;
use App\Services\Live\Providers\GoogleMeetProvider;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Creates or updates the provider meeting for a live class. Retries temporary errors. */
class SyncMeeting implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public int $uniqueFor = 60;

    public function __construct(public int $liveClassId) {}

    public function uniqueId(): string
    {
        return (string) $this->liveClassId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 30, 60, 180, 600];
    }

    public function handle(Providers $providers): void
    {
        $class = LiveClass::query()->with('account')->find($this->liveClassId);
        if (! $class || $class->status === LiveClass::CANCELLED || ! $class->account) {
            return;
        }
        $provider = $providers->for($class->provider);

        try {
            if (! $class->provider_meeting_id) {
                $details = $provider->create($class->account, $class);
                $class->fill([
                    'provider_meeting_id' => $details->id,
                    'join_url' => $details->joinUrl,
                    'host_url' => $details->hostUrl,
                    'passcode' => $details->passcode,
                ]);
            } else {
                $provider->update($class->account, $class);
                if (! $class->join_url && $provider instanceof GoogleMeetProvider) {
                    $class->join_url = $provider->refreshLink($class->account, $class);
                    $class->host_url = $class->join_url;
                }
            }
        } catch (MeetingProviderException $e) {
            $class->update(['last_error' => $e->getMessage(), 'sync_attempts' => $class->sync_attempts + 1]);
            if ($e->retryable && $this->attempts() < $this->tries) {
                $this->release($this->backoff()[$this->attempts() - 1] ?? 600);

                return;
            }
            $this->markFailed($class, $e->getMessage());

            return;
        }

        $class->fill([
            'status' => $class->join_url ? LiveClass::SCHEDULED : LiveClass::PENDING_LINK,
            'sync_state' => 'synced',
            'last_error' => null,
        ])->save();

        // Google can take a moment to attach the Meet link.
        if (! $class->join_url && $this->attempts() < $this->tries) {
            $this->release(30);
        }
    }

    public function failed(\Throwable $e): void
    {
        if ($class = LiveClass::query()->find($this->liveClassId)) {
            $this->markFailed($class, $e->getMessage());
        }
    }

    protected function markFailed(LiveClass $class, string $error): void
    {
        $class->update([
            // A class that already has a link keeps it; only a class without one is "failed".
            'status' => $class->join_url ? $class->status : LiveClass::FAILED,
            'sync_state' => 'failed',
            'last_error' => mb_substr($error, 0, 1000),
        ]);
        $class->teacher?->notify(new LiveClassSyncFailed($class));
    }
}

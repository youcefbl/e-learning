<?php

namespace App\Jobs;

use App\Models\LiveClass;
use App\Notifications\LiveClassSyncFailed;
use App\Services\Live\MeetingDetails;
use App\Services\Live\MeetingProviderException;
use App\Services\Live\Providers;
use App\Services\Live\Providers\GoogleMeetProvider;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Creates or updates the provider meeting for a live class. Retries temporary errors.
 *
 * The provider call happens outside any lock, so the class may change meanwhile. The result
 * is saved under a row lock after checking the class again:
 * - cancelled meanwhile: the meeting just created is kept on the row and deleted (DeleteMeeting);
 * - changed meanwhile (new revision): the meeting id is kept and the job syncs again with the
 *   latest data, so the provider ends up with the last version;
 * - otherwise the link is saved and the class is scheduled.
 * Runs that find no work (cancelled class) never change the status back.
 */
class SyncMeeting implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Provider attempts (errors and "link not ready yet") before the class is marked failed. */
    public const MAX_ATTEMPTS = 6;

    public int $tries = 10;

    public int $uniqueFor = 120;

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
        // A change during the provider call means one more round with the new data.
        for ($round = 0; $round < 3; $round++) {
            $class = LiveClass::query()->with('account')->find($this->liveClassId);
            if (! $class || $class->status === LiveClass::CANCELLED || ! $class->account) {
                return;
            }
            $revision = $class->revision;
            $provider = $providers->for($class->provider);
            $created = null;
            $link = null;

            try {
                if (! $class->provider_meeting_id) {
                    $created = $provider->create($class->account, $class);
                } else {
                    $provider->update($class->account, $class);
                    if (! $class->join_url && $provider instanceof GoogleMeetProvider) {
                        $link = $provider->refreshLink($class->account, $class);
                    }
                }
            } catch (MeetingProviderException $e) {
                $attempts = $this->recordError($e->getMessage());
                if ($attempts === null) {
                    return;
                }
                if ($e->retryable && $attempts < self::MAX_ATTEMPTS) {
                    $this->release($this->backoff()[$attempts - 1] ?? 600);

                    return;
                }
                $this->markFailed($e->getMessage());

                return;
            }

            $outcome = $this->save($created, $link, $revision);
            if ($outcome === 'gone' && $created) {
                // The class was deleted during the call: don't leave its meeting behind.
                $class->provider_meeting_id = $created->id;
                rescue(fn () => $provider->delete($class->account, $class));
            }
            if ($outcome === 'changed') {
                continue;
            }
            if ($outcome === 'no_link') {
                $this->waitForLink();
            }

            return;
        }
    }

    /** @return 'gone'|'cancelled'|'changed'|'no_link'|'done' */
    protected function save(?MeetingDetails $created, ?string $link, int $revision): string
    {
        return DB::transaction(function () use ($created, $link, $revision) {
            $class = LiveClass::query()->with('account')->lockForUpdate()->find($this->liveClassId);
            if (! $class) {
                return 'gone';
            }
            if ($created) {
                $class->fill([
                    'provider_meeting_id' => $created->id,
                    'join_url' => $created->joinUrl,
                    'host_url' => $created->hostUrl,
                    'passcode' => $created->passcode,
                ]);
            }
            if ($link) {
                $class->fill(['join_url' => $link, 'host_url' => $link]);
            }

            if ($class->status === LiveClass::CANCELLED) {
                $class->save();
                if ($created) {
                    DeleteMeeting::dispatch($class->id)->afterCommit();
                }

                return 'cancelled';
            }
            if ($class->revision !== $revision) {
                $class->save();

                return 'changed';
            }

            $class->fill([
                'status' => $class->join_url ? LiveClass::SCHEDULED : LiveClass::PENDING_LINK,
                'sync_state' => $class->join_url ? 'synced' : 'pending',
                'last_error' => null,
                'sync_attempts' => $class->join_url ? 0 : $class->sync_attempts,
            ])->save();

            return $class->join_url ? 'done' : 'no_link';
        });
    }

    /** Google can take a moment to attach the Meet link: ask again, then give up with a clear reason. */
    protected function waitForLink(): void
    {
        $attempts = $this->recordError(__('Google created the event but has not attached a Meet link yet.'));
        if ($attempts === null) {
            return;
        }
        if ($attempts < self::MAX_ATTEMPTS) {
            $this->release(30);

            return;
        }
        $this->markFailed(__('Google created the event but never attached a Meet link. Check that Google Meet is turned on for the account, then retry.'));
    }

    /** Counts a failed attempt; null when the class is gone or cancelled (nothing more to do). */
    protected function recordError(string $error): ?int
    {
        return DB::transaction(function () use ($error) {
            $class = LiveClass::query()->lockForUpdate()->find($this->liveClassId);
            if (! $class || $class->status === LiveClass::CANCELLED) {
                return null;
            }
            $class->update(['last_error' => mb_substr($error, 0, 1000), 'sync_attempts' => $class->sync_attempts + 1]);

            return $class->sync_attempts;
        });
    }

    public function failed(\Throwable $e): void
    {
        $this->markFailed($e->getMessage());
    }

    protected function markFailed(string $error): void
    {
        $class = DB::transaction(function () use ($error) {
            $class = LiveClass::query()->lockForUpdate()->find($this->liveClassId);
            if (! $class || $class->status === LiveClass::CANCELLED) {
                return null;
            }
            $class->update([
                // A class that already has a link keeps it; only a class without one is "failed".
                'status' => $class->join_url ? $class->status : LiveClass::FAILED,
                'sync_state' => 'failed',
                'last_error' => mb_substr($error, 0, 1000),
            ]);

            return $class;
        });
        $class?->teacher?->notify(new LiveClassSyncFailed($class));
    }
}

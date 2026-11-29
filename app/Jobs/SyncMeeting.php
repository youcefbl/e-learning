<?php

namespace App\Jobs;

use App\Models\LiveClass;
use App\Notifications\LiveClassSyncFailed;
use App\Services\Live\MeetingDetails;
use App\Services\Live\MeetingProviderException;
use App\Services\Live\Providers;
use App\Services\Live\Providers\GoogleMeetProvider;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\DB;

/**
 * Creates or updates the provider meeting for a live class. Retries temporary errors.
 *
 * The provider call happens outside any lock, so the class may change meanwhile. Every result
 * (success, error, "link not ready") is saved under a row lock and only for the revision the call
 * was made with:
 * - cancelled meanwhile: a meeting just created is kept on the row and deleted (DeleteMeeting);
 * - changed meanwhile (new revision): a created meeting id is kept, errors are not counted, and
 *   the job syncs again with the latest data, so the provider ends up with the last version;
 * - otherwise the link is saved and the class is scheduled, or the error is counted.
 * Runs that find no work (cancelled class) never change the status back.
 *
 * One job per class runs at a time (WithoutOverlapping). A change made while one runs queues
 * another (unique only until processing starts), and LiveTick re-queues any class left pending.
 */
class SyncMeeting implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /** Provider attempts (errors and "link not ready yet") before the class is marked failed. */
    public const MAX_ATTEMPTS = 6;

    /** Bounded by retryUntil(); the attempt budget is MAX_ATTEMPTS, counted on the class. */
    public int $tries = 0;

    public int $uniqueFor = 120;

    public function __construct(public int $liveClassId) {}

    public function uniqueId(): string
    {
        return (string) $this->liveClassId;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping('live-class-'.$this->liveClassId))->releaseAfter(15)->expireAfter(600)];
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addDay();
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
                    // Marked in the database before the first call and kept across retries (also manual
                    // ones): on a later attempt, Zoom first looks for a meeting this call may have made.
                    LiveClass::query()->whereKey($class->id)->whereNull('provider_create_started_at')->update(['provider_create_started_at' => now()]);
                    $created = $provider->create($class->account, $class);
                } else {
                    $provider->update($class->account, $class);
                    if (! $class->join_url && $provider instanceof GoogleMeetProvider) {
                        $link = $provider->refreshLink($class->account, $class);
                    }
                }
            } catch (MeetingProviderException $e) {
                $attempts = $this->recordError($e->getMessage(), $revision);
                if ($attempts === 'changed') {
                    continue; // the error was about older data: try again with the latest
                }
                if ($attempts === null) {
                    return;
                }
                if ($e->retryable && $attempts < self::MAX_ATTEMPTS) {
                    $this->release($this->backoff()[$attempts - 1] ?? 600);

                    return;
                }
                $this->markFailed($e->getMessage(), $revision);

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
                $this->waitForLink($revision);
            }

            return;
        }

        // Still changing after three rounds: run again shortly rather than stop here.
        $this->release(5);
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
    protected function waitForLink(int $revision): void
    {
        $attempts = $this->recordError(__('Google created the event but has not attached a Meet link yet.'), $revision);
        if ($attempts === 'changed') {
            $this->release(1);

            return;
        }
        if ($attempts === null) {
            return;
        }
        if ($attempts < self::MAX_ATTEMPTS) {
            $this->release(30);

            return;
        }
        $this->markFailed(__('Google created the event but never attached a Meet link. Check that Google Meet is turned on for the account, then retry.'), $revision);
    }

    /**
     * Counts a failed attempt for the revision the call was made with. Returns the new count,
     * 'changed' when the class has a newer revision (the error is stale, nothing is counted),
     * or null when the class is gone or cancelled.
     */
    protected function recordError(string $error, int $revision): int|string|null
    {
        return DB::transaction(function () use ($error, $revision) {
            $class = LiveClass::query()->lockForUpdate()->find($this->liveClassId);
            if (! $class || $class->status === LiveClass::CANCELLED) {
                return null;
            }
            if ($class->revision !== $revision) {
                return 'changed';
            }
            $class->update(['last_error' => mb_substr($error, 0, 1000), 'sync_attempts' => $class->sync_attempts + 1]);

            return $class->sync_attempts;
        });
    }

    public function failed(\Throwable $e): void
    {
        $this->markFailed($e->getMessage());
    }

    /** Marks the class failed, unless it was cancelled or changed since ($revision null: any). */
    protected function markFailed(string $error, ?int $revision = null): void
    {
        $class = DB::transaction(function () use ($error, $revision) {
            $class = LiveClass::query()->lockForUpdate()->find($this->liveClassId);
            if (! $class || $class->status === LiveClass::CANCELLED || ($revision !== null && $class->revision !== $revision)) {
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

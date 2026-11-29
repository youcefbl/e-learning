<?php

namespace App\Jobs;

use App\Models\LiveAttendance;
use App\Models\LiveClass;
use App\Models\User;
use App\Services\Live\Providers;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * After a class ends: pull the participant list and match people to students.
 *
 * A participant with an email is matched by that email only. One without an email is matched by
 * name only when exactly one student of the group has that name. Anyone else stays unassigned
 * for the teacher to review. The import replaces the previous one in one transaction.
 */
class SyncAttendance implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** Providers prepare their reports some minutes after the meeting: wait and ask again. @var list<int> */
    public array $backoff = [600, 1800, 3600];

    public function __construct(public int $liveClassId) {}

    public function handle(Providers $providers): void
    {
        $class = LiveClass::query()->with(['account', 'group.enrollments.user'])->find($this->liveClassId);
        if (! $class?->provider_meeting_id || ! $class->account) {
            return;
        }

        $rows = $providers->for($class->provider)->participants($class->account, $class);
        $students = $class->group->enrollments->where('status', '!=', 'cancelled')->pluck('user')->filter();
        $byEmail = $students->keyBy(fn (User $u) => Str::lower($u->email));
        $key = fn (?string $name) => Str::lower(Str::squish((string) $name));
        $byName = $students->groupBy(fn (User $u) => $key($u->name))->filter(fn ($same) => $same->count() === 1)->map->first();

        DB::transaction(function () use ($class, $rows, $byEmail, $byName, $key) {
            LiveAttendance::query()->where('live_class_id', $class->id)->where('source', 'provider')->delete();
            foreach ($rows as $row) {
                $user = $row['email']
                    ? $byEmail->get(Str::lower($row['email']))
                    : ($row['name'] ? $byName->get($key($row['name'])) : null);
                LiveAttendance::query()->create([
                    'live_class_id' => $class->id,
                    'user_id' => $user?->id,
                    'name' => $row['name'],
                    'email' => $row['email'],
                    'joined_at' => $row['joined_at'],
                    'left_at' => $row['left_at'],
                    'duration_seconds' => $row['duration_seconds'],
                    'source' => 'provider',
                ]);
            }
            $class->forceFill(['attendance_synced_at' => now()])->save();
        });
    }
}

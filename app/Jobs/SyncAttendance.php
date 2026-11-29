<?php

namespace App\Jobs;

use App\Models\LiveAttendance;
use App\Models\LiveClass;
use App\Models\User;
use App\Services\Live\Providers;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;

/** After a class ends: pull the participant list and match people to students by email, then by name. */
class SyncAttendance implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $liveClassId) {}

    public function handle(Providers $providers): void
    {
        $class = LiveClass::query()->with(['account', 'group.enrollments.user'])->find($this->liveClassId);
        if (! $class?->provider_meeting_id || ! $class->account) {
            return;
        }

        $rows = $providers->for($class->provider)->participants($class->account, $class);
        $students = $class->group->enrollments->pluck('user')->filter();
        $byEmail = $students->keyBy(fn (User $u) => Str::lower($u->email));
        $byName = $students->keyBy(fn (User $u) => Str::lower(trim($u->name)));

        LiveAttendance::query()->where('live_class_id', $class->id)->where('source', 'provider')->delete();
        foreach ($rows as $row) {
            $user = ($row['email'] ? $byEmail->get(Str::lower($row['email'])) : null) ?? ($row['name'] ? $byName->get(Str::lower(trim($row['name']))) : null);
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
    }
}

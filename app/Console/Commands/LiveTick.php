<?php

namespace App\Console\Commands;

use App\Jobs\SyncAttendance;
use App\Jobs\SyncMeeting;
use App\Models\LiveClass;
use App\Notifications\LiveClassReminder;
use App\Services\Live\LiveClasses;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

#[Signature('taalim:live-tick')]
#[Description('Live class reminders, attendance collection and pending meeting syncs (runs every minute)')]
class LiveTick extends Command
{
    public function handle(LiveClasses $live): int
    {
        $sent = 0;
        foreach ((array) setting('live.reminder_minutes_before', [1440, 60]) as $minutes) {
            $minutes = (int) $minutes;
            // Classes starting in [minutes, minutes + 1): each minute's run picks up its own slice.
            LiveClass::query()->where('status', LiveClass::SCHEDULED)
                ->whereBetween('starts_at', [now()->addMinutes($minutes), now()->addMinutes($minutes + 1)])
                ->get()
                ->each(function (LiveClass $class) use ($minutes, $live, &$sent) {
                    if (Cache::add("live.reminder.{$class->id}.{$minutes}.{$class->starts_at->timestamp}", true, now()->addDays(2))) {
                        Notification::send($live->students($class), new LiveClassReminder($class, $minutes));
                        $sent++;
                    }
                });
        }

        // Attendance: 20 minutes after the end, for classes of the last 3 days.
        LiveClass::query()->where('status', LiveClass::SCHEDULED)->whereNull('attendance_synced_at')
            ->whereNotNull('provider_meeting_id')->where('provider', '!=', 'fake')
            ->whereRaw("starts_at + (duration_minutes || ' minutes')::interval < ?", [now()->subMinutes(20)])
            ->where('starts_at', '>', now()->subDays(3))
            ->pluck('id')
            ->each(fn ($id) => Cache::add("live.attendance.{$id}", true, now()->addHours(6)) && SyncAttendance::dispatch($id));

        // Safety net: a class whose provider sync is still pending after 3 minutes (a lost or dropped
        // job) is queued again. SyncMeeting is unique per class, so this never runs it twice at once.
        // Classes with a recorded error are waiting out their own retry delay and are left alone.
        LiveClass::query()->where('sync_state', 'pending')->where('status', '!=', LiveClass::CANCELLED)
            ->whereNull('last_error')
            ->where('updated_at', '<', now()->subMinutes(3))
            ->whereRaw("starts_at + (duration_minutes || ' minutes')::interval > ?", [now()])
            ->pluck('id')
            ->each(fn ($id) => SyncMeeting::dispatch($id));

        $this->info("Reminders: {$sent}");

        return self::SUCCESS;
    }
}

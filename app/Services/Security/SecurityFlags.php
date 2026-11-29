<?php

namespace App\Services\Security;

use App\Models\ContentAccess;
use App\Models\SecurityFlag;
use App\Models\SignIn;
use App\Models\User;
use App\Services\Auth\SignIns;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * Raises "Accounts to check" (security plan S3). One open flag per account and rule: a repeat
 * updates it. With the setting on, a flag also freezes the account's access to content until
 * the office reviews it (the account itself keeps working: payments, messages).
 */
class SecurityFlags
{
    /** @param  array<string, mixed>  $details */
    public function raise(User $user, string $rule, array $details = []): SecurityFlag
    {
        $flag = SecurityFlag::query()->open()->where('user_id', $user->id)->where('rule', $rule)->first();

        if ($flag) {
            $flag->forceFill([
                'details' => $details + ['times' => (int) ($flag->details['times'] ?? 1) + 1],
            ])->save();
        } else {
            $flag = SecurityFlag::query()->create(['user_id' => $user->id, 'rule' => $rule, 'details' => $details + ['times' => 1]]);
            activity('security')->performedOn($user)->withProperties(['rule' => $rule] + $details)->event('flagged')->log('security.flagged');
        }

        if (setting('security.freeze_on_flag', false) && ! $user->content_frozen_at && ! $user->hasAnyRole(SignIns::UNLIMITED_ROLES)) {
            $user->forceFill(['content_frozen_at' => now()])->saveQuietly();
        }

        return $flag;
    }

    /** Runs every 10 minutes (taalim:security-scan). Returns the number of flags raised or updated. */
    public function scan(): int
    {
        $count = 0;

        // More video opened in the last hour than three hours of watching.
        $hour = now()->subHour();
        $fast = ContentAccess::query()
            ->join('lessons', 'lessons.id', '=', 'content_access.lesson_id')
            ->where('content_access.kind', ContentAccess::VIDEO)->where('content_access.created_at', '>=', $hour)
            ->groupBy('content_access.user_id')
            ->havingRaw('SUM(lessons.duration_seconds) > ?', [3 * 3600])
            ->select('content_access.user_id', DB::raw('SUM(lessons.duration_seconds) AS seconds'), DB::raw('COUNT(*) AS videos'))
            ->get();
        foreach ($fast as $row) {
            $count += $this->raiseFor($row->user_id, SecurityFlag::FAST_VIEWING, ['videos' => (int) $row->videos, 'minutes' => intdiv((int) $row->seconds, 60)]);
        }

        // Used from many different networks in a day: often one account shared by a group.
        $threshold = max(2, (int) setting('security.flag_networks_per_day', 10));
        $day = now()->subDay();
        $ips = ContentAccess::query()->where('created_at', '>=', $day)->whereNotNull('ip')->select('user_id', 'ip')
            ->union(SignIn::query()->where('created_at', '>=', $day)->whereNotNull('ip')->select('user_id', 'ip'));
        $many = DB::query()->fromSub($ips, 'seen')->groupBy('user_id')
            ->havingRaw('COUNT(DISTINCT ip) >= ?', [$threshold])
            ->select('user_id', DB::raw('COUNT(DISTINCT ip) AS networks'))->get();
        foreach ($many as $row) {
            $count += $this->raiseFor($row->user_id, SecurityFlag::MANY_NETWORKS, ['networks' => (int) $row->networks]);
        }

        // Refused at sign-in for the device limit three times or more in a week.
        $refused = Activity::query()->where('log_name', 'security')->where('event', 'device_limit')
            ->where('created_at', '>=', now()->subWeek())->where('subject_type', (new User)->getMorphClass())
            ->groupBy('subject_id')->havingRaw('COUNT(*) >= 3')
            ->select('subject_id', DB::raw('COUNT(*) AS attempts'))->get();
        foreach ($refused as $row) {
            $count += $this->raiseFor((int) $row->subject_id, SecurityFlag::DEVICE_LIMIT, ['attempts' => (int) $row->attempts]);
        }

        return $count;
    }

    /** Raise once per rule and day: a scan every 10 minutes should not bump the same flag each time. */
    protected function raiseFor(int $userId, string $rule, array $details): int
    {
        $recent = SecurityFlag::query()->where('user_id', $userId)->where('rule', $rule)
            ->where('updated_at', '>=', now()->subDay())->exists();
        $user = User::query()->find($userId);

        if ($recent || ! $user || $user->hasAnyRole(SignIns::UNLIMITED_ROLES)) {
            return 0;
        }
        $this->raise($user, $rule, $details);

        return 1;
    }
}

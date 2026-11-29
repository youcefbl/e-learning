<?php

namespace App\Services\Security;

use App\Exceptions\ApiError;
use App\Models\ContentAccess;
use App\Models\Lesson;
use App\Models\Media;
use App\Models\SecurityFlag;
use App\Models\User;
use App\Services\Auth\SignIns;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Every lesson, video, PDF and file a student opens goes through here (security plan S3):
 * limits per account, an access log kept as evidence, and the office's content freeze.
 *
 * Limits count different items: opening the same lesson again, or refreshing an expired
 * video link, does not count twice in the same window. Teachers and staff are not limited.
 */
class ContentGuard
{
    /** kind => [setting with the limit, default, window in seconds, counter shared by kinds] */
    protected const LIMITS = [
        ContentAccess::LESSON => ['security.lessons_per_hour', 60, 3600, 'lessons'],
        ContentAccess::VIDEO => ['security.videos_per_hour', 30, 3600, 'videos'],
        ContentAccess::PDF => ['security.files_per_day', 30, 86400, 'files'],
        ContentAccess::DOWNLOAD => ['security.files_per_day', 30, 86400, 'files'],
    ];

    public function __construct(protected SignIns $signIns, protected SecurityFlags $flags) {}

    public function isExempt(User $user): bool
    {
        return $user->hasAnyRole(SignIns::UNLIMITED_ROLES);
    }

    /** Refuse frozen accounts, count against the limit and log the access. */
    public function open(User $user, Request $request, string $kind, Lesson $lesson, ?Media $media = null): void
    {
        if ($this->isExempt($user)) {
            return;
        }

        if ($user->content_frozen_at) {
            throw new ApiError('content_frozen', __('Access to lessons is paused on this account while the school checks how it is used. Contact the school office.'), 403);
        }

        [$setting, $default, $window, $counter] = self::LIMITS[$kind];
        $item = $media?->id ?? $lesson->id;
        $seen = "content-seen:{$user->id}:{$kind}:{$item}";
        if (! Cache::add($seen, 1, $window)) {
            return; // the same item again within the window: already counted and logged
        }

        $limit = (int) setting($setting, $default);
        $key = "content-limit:{$user->id}:{$counter}";
        if ($limit > 0 && RateLimiter::tooManyAttempts($key, $limit)) {
            Cache::forget($seen);
            $this->log($user, $request, ContentAccess::LIMIT, $lesson, $media);
            $this->flags->raise($user, SecurityFlag::LIMIT_REACHED, ['limit' => $counter, 'max' => $limit]);

            throw new ApiError('content_limit', match ($counter) {
                'files' => __('You opened a lot of files today. Try again tomorrow, or contact the school office.'),
                default => __('You opened a lot of lessons in a short time. Take a break and try again in an hour.'),
            }, 429, ['retry_after' => RateLimiter::availableIn($key)]);
        }

        RateLimiter::hit($key, $window);
        $this->log($user, $request, $kind, $lesson, $media);
    }

    protected function log(User $user, Request $request, string $kind, Lesson $lesson, ?Media $media): void
    {
        ContentAccess::query()->create([
            'user_id' => $user->id,
            'sign_in_id' => $this->signIns->current($request)?->id,
            'course_id' => $lesson->course_id,
            'lesson_id' => $lesson->id,
            'media_id' => $media?->id,
            'kind' => $kind,
            'ip' => $request->ip(),
        ]);
    }
}

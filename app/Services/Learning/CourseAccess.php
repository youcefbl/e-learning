<?php

namespace App\Services\Learning;

use App\Enums\CourseStatus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;

/**
 * Who may open what.
 *
 * - Teachers of a course and staff with courses.manage_all: everything.
 * - Students: an active enrollment, plus either a staff enrollment (granted at the
 *   office) or a current subscription whose plan covers the course.
 * - Free preview lessons of published courses: any signed-in user.
 */
class CourseAccess
{
    /** @var array<string, mixed> per-request memo */
    protected array $memo = [];

    protected ?int $memoRequest = null;

    /** The memo lives for one request only (controllers can outlive a request, e.g. in tests or Octane). */
    protected function fresh(): void
    {
        $id = app()->bound('request') ? spl_object_id(request()) : null;
        if ($id !== $this->memoRequest) {
            $this->memo = [];
            $this->memoRequest = $id;
        }
    }

    public function canManage(User $user, Course $course): bool
    {
        $this->fresh();

        return $this->memo["manage.{$user->id}.{$course->id}"] ??= $course->isEditableBy($user);
    }

    public function enrollment(User $user, Course $course): ?Enrollment
    {
        $this->fresh();
        $key = "enr.{$user->id}.{$course->id}";
        if (! array_key_exists($key, $this->memo)) {
            $this->memo[$key] = Enrollment::query()->where('user_id', $user->id)->where('course_id', $course->id)->first();
        }

        return $this->memo[$key];
    }

    public function coveringSubscription(User $user, Course $course): ?Subscription
    {
        $this->fresh();
        $key = "sub.{$user->id}.{$course->id}";
        if (! array_key_exists($key, $this->memo)) {
            $this->memo[$key] = Subscription::query()
                ->where('user_id', $user->id)
                ->current()
                ->whereHas('plan', fn ($q) => $q->where('scope', Plan::SCOPE_ALL)
                    ->orWhereHas('courses', fn ($c) => $c->whereKey($course->id)))
                ->orderByDesc('paid_until')
                ->first();
        }

        return $this->memo[$key];
    }

    public function canEnroll(User $user, Course $course): bool
    {
        return $course->status === CourseStatus::Published && $this->coveringSubscription($user, $course) !== null;
    }

    /** Why a student can't open the course, for a clear message in the app. */
    public function denialReason(User $user, Course $course): ?string
    {
        if ($this->canLearn($user, $course)) {
            return null;
        }
        if (! $this->enrollment($user, $course)?->isActive()) {
            return $this->coveringSubscription($user, $course) ? 'not_enrolled' : 'subscription_required';
        }

        return 'subscription_expired';
    }

    public function canLearn(User $user, Course $course): bool
    {
        if ($this->canManage($user, $course)) {
            return true;
        }

        $enrollment = $this->enrollment($user, $course);
        if (! $enrollment?->isActive()) {
            return false;
        }

        return $enrollment->source === Enrollment::SOURCE_STAFF || $this->coveringSubscription($user, $course) !== null;
    }

    public function canViewLesson(User $user, Lesson $lesson): bool
    {
        $course = $lesson->course;

        return $this->canLearn($user, $course)
            || ($lesson->is_preview && $course->status === CourseStatus::Published);
    }
}

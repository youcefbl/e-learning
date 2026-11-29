<?php

namespace App\Services\Live;

use App\Exceptions\ApiError;
use App\Jobs\DeleteMeeting;
use App\Jobs\SyncMeeting;
use App\Models\ClassGroup;
use App\Models\Enrollment;
use App\Models\HostingAccount;
use App\Models\LiveClass;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\LiveClassChanged;
use App\Services\Learning\CourseAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class LiveClasses
{
    public function __construct(protected CourseAccess $access) {}

    /** Groups a user may schedule classes for. */
    public function groupsFor(User $user): Builder
    {
        return ClassGroup::query()->where('is_active', true)
            ->when(! $user->can('courses.manage_all'), fn ($q) => $q->where(fn ($q) => $q
                ->where('teacher_id', $user->id)
                ->orWhereHas('course', fn ($c) => $c->where('owner_id', $user->id)->orWhereHas('teachers', fn ($t) => $t->whereKey($user->id)))));
    }

    /** Accounts a teacher can use: organisation accounts plus their own. */
    public function accountsFor(User $user): Builder
    {
        return HostingAccount::query()->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('owner_user_id')->orWhere('owner_user_id', $user->id))
            ->orderByDesc('is_default')->orderBy('label');
    }

    /**
     * @param  array{class_group_id: int, title: string, description?: ?string, starts_at: string, duration_minutes: int, hosting_account_id?: ?int}  $data
     * @return array{class: LiveClass, warnings: list<string>}
     */
    public function schedule(User $teacher, array $data): array
    {
        $group = $this->groupsFor($teacher)->with('course')->find($data['class_group_id'])
            ?? throw new ApiError('forbidden', __('You cannot schedule classes for this group.'), 403);
        $account = $this->pickAccount($teacher, $data['hosting_account_id'] ?? null);
        $start = CarbonImmutable::parse($data['starts_at'])->utc();

        if ($start->lt(now()->subMinutes(5))) {
            throw ValidationException::withMessages(['starts_at' => __('The class must start in the future.')]);
        }
        $class = DB::transaction(function () use ($account, $start, $data, $group, $teacher) {
            $this->lockAccount($account);
            $this->assertAccountFree($account, $start, (int) $data['duration_minutes']);

            return LiveClass::query()->create([
                'course_id' => $group->course_id,
                'class_group_id' => $group->id,
                'teacher_id' => $teacher->id,
                'hosting_account_id' => $account->id,
                'provider' => $account->provider,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'starts_at' => $start,
                'duration_minutes' => (int) $data['duration_minutes'],
                'status' => LiveClass::PENDING_LINK,
            ]);
        });
        SyncMeeting::dispatch($class->id)->afterCommit();

        return ['class' => $class, 'warnings' => $this->warnings($group, $account)];
    }

    /** @param  array{title?: string, description?: ?string, starts_at?: string, duration_minutes?: int}  $data */
    public function update(LiveClass $class, array $data): LiveClass
    {
        $timeChanged = isset($data['starts_at']) || isset($data['duration_minutes']);

        $class = DB::transaction(function () use ($class, $data, $timeChanged) {
            if ($class->account) {
                $this->lockAccount($class->account);
            }
            $class = LiveClass::query()->with('account')->lockForUpdate()->findOrFail($class->id);
            if (in_array($class->state(), ['ended', 'cancelled'], true)) {
                throw new ApiError('invalid_status', __('This class can no longer be changed.'), 409);
            }

            $start = isset($data['starts_at']) ? CarbonImmutable::parse($data['starts_at'])->utc() : $class->starts_at;
            $duration = (int) ($data['duration_minutes'] ?? $class->duration_minutes);
            if ($timeChanged && $class->account) {
                $this->assertAccountFree($class->account, $start, $duration, except: $class->id);
            }

            $class->update(array_filter([
                'title' => $data['title'] ?? null,
                'starts_at' => $start,
                'duration_minutes' => $duration,
            ]) + (array_key_exists('description', $data) ? ['description' => $data['description']] : []) + [
                'sync_state' => 'pending',
                'revision' => $class->revision + 1,
            ]);

            return $class;
        });
        SyncMeeting::dispatch($class->id)->afterCommit();

        if ($timeChanged) {
            Notification::send($this->students($class), new LiveClassChanged($class, 'rescheduled'));
        }

        return $class;
    }

    public function cancel(LiveClass $class, ?string $reason = null): void
    {
        $class = DB::transaction(function () use ($class, $reason) {
            $class = LiveClass::query()->lockForUpdate()->findOrFail($class->id);
            if ($class->status === LiveClass::CANCELLED) {
                return null;
            }
            // The new revision tells a meeting sync still in flight that its result is stale:
            // it deletes the meeting it created instead of saving it (SyncMeeting).
            $class->update(['status' => LiveClass::CANCELLED, 'cancel_reason' => $reason, 'revision' => $class->revision + 1]);
            if ($class->provider_meeting_id) {
                DeleteMeeting::dispatch($class->id)->afterCommit();
            }

            return $class;
        });
        if ($class && $class->state() !== 'ended') {
            Notification::send($this->students($class), new LiveClassChanged($class, 'cancelled'));
        }
    }

    /** Students of the class's group. */
    public function students(LiveClass $class): Collection
    {
        return User::query()->whereIn('id', Enrollment::query()->select('user_id')
            ->where('class_group_id', $class->class_group_id)->where('status', '!=', 'cancelled'))->get();
    }

    /** May see the class (schedule, details): its teacher or a member of its group. */
    public function canAttend(User $user, LiveClass $class): bool
    {
        return $user->id === $class->teacher_id
            || Enrollment::query()->where('user_id', $user->id)->where('class_group_id', $class->class_group_id)->where('status', '!=', 'cancelled')->exists();
    }

    /**
     * Why the user may not join the class, or null if they may. Students follow the same rule as
     * for the course's lessons (CourseAccess): an active enrollment in the class's group, plus a
     * staff enrollment or a current subscription covering the course. Teachers and staff always may.
     *
     * @return 'not_in_group'|'subscription_required'|'subscription_expired'|null
     */
    public function joinDenial(User $user, LiveClass $class): ?string
    {
        $class->loadMissing('course');
        if ($user->id === $class->teacher_id || $user->can('courses.manage_all') || $this->access->canManage($user, $class->course)) {
            return null;
        }
        $enrollment = $this->access->enrollment($user, $class->course);
        if (! $enrollment?->isActive() || $enrollment->class_group_id !== $class->class_group_id) {
            return 'not_in_group';
        }

        if ($this->access->canLearn($user, $class->course)) {
            return null;
        }

        return Subscription::query()->where('user_id', $user->id)->whereNotNull('paid_until')->exists() ? 'subscription_expired' : 'subscription_required';
    }

    public function joinDenialMessage(string $reason): string
    {
        return match ($reason) {
            'subscription_required' => __('Live classes of this course need a subscription that includes it.'),
            'subscription_expired' => __('Your subscription has ended. Renew it to join live classes.'),
            default => __('You are not in this class\'s group.'),
        };
    }

    protected function pickAccount(User $teacher, ?int $id): HostingAccount
    {
        $query = $this->accountsFor($teacher)->where('status', '!=', 'error');

        return ($id ? $query->find($id) : $query->first())
            ?? throw new ApiError('no_hosting_account', __('No Zoom or Google account is available. Ask the school to connect one.'), 422);
    }

    /** Serialises bookings on one account, so two teachers can't both pass the availability check. */
    protected function lockAccount(HostingAccount $account): void
    {
        DB::select('select pg_advisory_xact_lock(?, ?)', [hexdec('7a11'), $account->id]);
    }

    /** One host account runs one meeting at a time (Zoom licence rule; same practice for Meet). */
    protected function assertAccountFree(HostingAccount $account, CarbonImmutable $start, int $minutes, ?int $except = null): void
    {
        if ($account->provider === 'fake') {
            return;
        }
        $end = $start->addMinutes($minutes);
        $clash = LiveClass::query()->where('hosting_account_id', $account->id)
            ->where('status', '!=', LiveClass::CANCELLED)
            ->when($except, fn ($q) => $q->whereKeyNot($except))
            ->where('starts_at', '<', $end)
            ->whereRaw("starts_at + (duration_minutes || ' minutes')::interval > ?", [$start])
            ->first();

        if ($clash) {
            throw new ApiError('account_busy', __('":account" already hosts ":title" at that time. Choose another time or account.', [
                'account' => $account->label, 'title' => $clash->title,
            ]), 409);
        }
    }

    /** @return list<string> */
    protected function warnings(ClassGroup $group, HostingAccount $account): array
    {
        $students = $group->enrollments()->where('status', '!=', 'cancelled')->count();
        $warnings = [];
        if ($students + 1 > $account->capacity) {
            $warnings[] = __('The group has :n students but ":account" allows :c participants.', ['n' => $students, 'account' => $account->label, 'c' => $account->capacity]);
        }

        return $warnings;
    }
}

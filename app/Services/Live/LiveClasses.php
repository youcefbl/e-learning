<?php

namespace App\Services\Live;

use App\Exceptions\ApiError;
use App\Jobs\DeleteMeeting;
use App\Jobs\SyncMeeting;
use App\Models\ClassGroup;
use App\Models\Enrollment;
use App\Models\HostingAccount;
use App\Models\LiveClass;
use App\Models\User;
use App\Notifications\LiveClassChanged;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class LiveClasses
{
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
        $this->assertAccountFree($account, $start, (int) $data['duration_minutes']);

        $class = DB::transaction(fn () => LiveClass::query()->create([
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
        ]));
        SyncMeeting::dispatch($class->id)->afterCommit();

        return ['class' => $class, 'warnings' => $this->warnings($group, $account)];
    }

    /** @param  array{title?: string, description?: ?string, starts_at?: string, duration_minutes?: int}  $data */
    public function update(LiveClass $class, array $data): LiveClass
    {
        if (in_array($class->state(), ['ended', 'cancelled'], true)) {
            throw new ApiError('invalid_status', __('This class can no longer be changed.'), 409);
        }

        $timeChanged = isset($data['starts_at']) || isset($data['duration_minutes']);
        $start = isset($data['starts_at']) ? CarbonImmutable::parse($data['starts_at'])->utc() : $class->starts_at;
        $duration = (int) ($data['duration_minutes'] ?? $class->duration_minutes);
        if ($timeChanged && $class->account) {
            $this->assertAccountFree($class->account, $start, $duration, except: $class->id);
        }

        $class->update(array_filter([
            'title' => $data['title'] ?? null,
            'starts_at' => $start,
            'duration_minutes' => $duration,
        ]) + (array_key_exists('description', $data) ? ['description' => $data['description']] : []) + ['sync_state' => 'pending']);
        SyncMeeting::dispatch($class->id)->afterCommit();

        if ($timeChanged) {
            Notification::send($this->students($class), new LiveClassChanged($class, 'rescheduled'));
        }

        return $class;
    }

    public function cancel(LiveClass $class, ?string $reason = null): void
    {
        if ($class->status === LiveClass::CANCELLED) {
            return;
        }
        $class->update(['status' => LiveClass::CANCELLED, 'cancel_reason' => $reason]);
        if ($class->provider_meeting_id) {
            DeleteMeeting::dispatch($class->id)->afterCommit();
        }
        if ($class->state() !== 'ended') {
            Notification::send($this->students($class), new LiveClassChanged($class, 'cancelled'));
        }
    }

    /** Students of the class's group. */
    public function students(LiveClass $class): Collection
    {
        return User::query()->whereIn('id', Enrollment::query()->select('user_id')
            ->where('class_group_id', $class->class_group_id)->where('status', '!=', 'cancelled'))->get();
    }

    public function canAttend(User $user, LiveClass $class): bool
    {
        return $user->id === $class->teacher_id
            || Enrollment::query()->where('user_id', $user->id)->where('class_group_id', $class->class_group_id)->where('status', '!=', 'cancelled')->exists();
    }

    protected function pickAccount(User $teacher, ?int $id): HostingAccount
    {
        $query = $this->accountsFor($teacher)->where('status', '!=', 'error');

        return ($id ? $query->find($id) : $query->first())
            ?? throw new ApiError('no_hosting_account', __('No Zoom or Google account is available. Ask the school to connect one.'), 422);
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

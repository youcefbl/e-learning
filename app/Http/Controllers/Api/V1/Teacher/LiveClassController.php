<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Exceptions\ApiError;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\LiveClassResource;
use App\Jobs\SyncMeeting;
use App\Models\ClassGroup;
use App\Models\HostingAccount;
use App\Models\LiveAttendance;
use App\Models\LiveClass;
use App\Services\Live\LiveClasses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Scheduling live classes.
 *
 * @tags Teacher · Live classes
 */
class LiveClassController extends Controller
{
    public function __construct(protected LiveClasses $live) {}

    /** Groups and hosting accounts the teacher can use in the scheduler. */
    public function options(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('live.schedule'), 403);

        return response()->json([
            'groups' => $this->live->groupsFor($request->user())->with('course')->withCount(['enrollments' => fn ($q) => $q->where('status', '!=', 'cancelled')])->get()
                ->map(fn (ClassGroup $g) => ['id' => $g->id, 'name' => $g->name, 'course' => $g->course->translate('title'), 'students' => $g->enrollments_count]),
            'accounts' => $this->live->accountsFor($request->user())->get()
                ->map(fn (HostingAccount $a) => ['id' => $a->id, 'label' => $a->label, 'provider' => $a->provider, 'capacity' => $a->capacity, 'status' => $a->status, 'is_default' => $a->is_default]),
            'timezone' => config('taalim.default_timezone'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('live.schedule'), 403);
        $data = $request->validate([
            'class_group_id' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'starts_at' => ['required', 'date'],
            'duration_minutes' => ['required', 'integer', 'min:15', 'max:300'],
            'hosting_account_id' => ['nullable', 'integer'],
        ]);

        ['class' => $class, 'warnings' => $warnings] = $this->live->schedule($request->user(), $data);

        return (new LiveClassResource($class->load(['course', 'group', 'teacher', 'account'])))
            ->additional(['warnings' => $warnings])->response()->setStatusCode(201);
    }

    public function update(Request $request, LiveClass $liveClass): LiveClassResource
    {
        $this->authorizeTeacher($request, $liveClass);
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:160'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'starts_at' => ['sometimes', 'date', 'after:now'],
            'duration_minutes' => ['sometimes', 'integer', 'min:15', 'max:300'],
        ]);

        return new LiveClassResource($this->live->update($liveClass, $data)->load(['course', 'group', 'teacher', 'account']));
    }

    public function cancel(Request $request, LiveClass $liveClass): Response
    {
        $this->authorizeTeacher($request, $liveClass);
        $this->live->cancel($liveClass, $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null);

        return response()->noContent();
    }

    /** Retry creating the meeting after an error (e.g. account fixed). */
    public function retry(Request $request, LiveClass $liveClass): LiveClassResource
    {
        $this->authorizeTeacher($request, $liveClass);
        DB::transaction(function () use ($liveClass) {
            $class = LiveClass::query()->lockForUpdate()->findOrFail($liveClass->id);
            // A cancelled or finished class stays as it is.
            if (in_array($class->state(), ['cancelled', 'ended'], true)) {
                throw new ApiError('invalid_status', __('This class can no longer be changed.'), 409);
            }
            $class->update(['status' => $class->join_url ? LiveClass::SCHEDULED : LiveClass::PENDING_LINK, 'sync_state' => 'pending', 'sync_attempts' => 0]);
        });
        SyncMeeting::dispatch($liveClass->id)->afterCommit();
        $liveClass->refresh();

        return new LiveClassResource($liveClass->load(['course', 'group', 'teacher', 'account']));
    }

    /** Who joined: students of the group with join clicks and provider attendance. */
    public function attendance(Request $request, LiveClass $liveClass): JsonResponse
    {
        $this->authorizeTeacher($request, $liveClass);
        $rows = LiveAttendance::query()->where('live_class_id', $liveClass->id)->get();
        $byUser = $rows->whereNotNull('user_id')->groupBy('user_id');

        return response()->json([
            'students' => $this->live->students($liveClass)->map(fn ($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'clicked_join' => $byUser->get($u->id)?->contains('source', 'join_click') ?? false,
                'minutes' => (int) round(($byUser->get($u->id)?->where('source', 'provider')->sum('duration_seconds') ?? 0) / 60),
            ])->values(),
            // Participants the import could not tie to one student (guest, other email, shared name).
            // The email is masked (decision 60: teachers don't see students' contact details).
            'unmatched' => $rows->whereNull('user_id')->where('source', 'provider')->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'email' => $this->maskEmail($r->email), 'minutes' => (int) round($r->duration_seconds / 60)])->values(),
            'synced_at' => $liveClass->attendance_synced_at?->toIso8601String(),
        ]);
    }

    /** Ties an unmatched participant to a student of the group (or unties it with `user_id: null`). */
    public function assignAttendance(Request $request, LiveClass $liveClass, LiveAttendance $attendance): JsonResponse
    {
        $this->authorizeTeacher($request, $liveClass);
        if ($attendance->live_class_id !== $liveClass->id || $attendance->source !== 'provider') {
            throw new ApiError('not_found', __('Not found.'), 404);
        }
        $userId = $request->validate(['user_id' => ['present', 'nullable', 'integer']])['user_id'];
        if ($userId !== null && ! $this->live->students($liveClass)->contains('id', $userId)) {
            throw ValidationException::withMessages(['user_id' => __('This student is not in the class\'s group.')]);
        }
        // Kept when the provider report is imported again (SyncAttendance).
        $attendance->update(['user_id' => $userId, 'matched_manually' => true]);

        return $this->attendance($request, $liveClass);
    }

    protected function authorizeTeacher(Request $request, LiveClass $class): void
    {
        if ($class->teacher_id !== $request->user()->id && ! $request->user()->can('courses.manage_all')) {
            throw new ApiError('forbidden', __('You are not allowed to do this.'), 403);
        }
    }

    /** "ya***@gmail.com": enough to recognise a participant, not to contact them. */
    protected function maskEmail(?string $email): ?string
    {
        if (! $email || ! str_contains($email, '@')) {
            return null;
        }
        [$local, $domain] = explode('@', $email, 2);

        return mb_substr($local, 0, 2).'***@'.$domain;
    }
}

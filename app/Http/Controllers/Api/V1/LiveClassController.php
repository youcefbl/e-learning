<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiError;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\LiveClassResource;
use App\Models\Enrollment;
use App\Models\LiveAttendance;
use App\Models\LiveClass;
use App\Models\LiveRegistrant;
use App\Models\User;
use App\Services\Live\LiveClasses;
use App\Services\Live\Providers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Live classes for the signed-in student (their groups) or teacher (classes they teach).
 *
 * @tags Live classes
 */
class LiveClassController extends Controller
{
    public function __construct(protected LiveClasses $live) {}

    /** `scope=upcoming` (default, soonest first) or `past` (latest first). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $past = $request->query('scope') === 'past';

        $classes = LiveClass::query()
            ->with(['course', 'group', 'teacher', 'account'])
            ->where(fn ($q) => $q->where('teacher_id', $user->id)
                ->orWhereIn('class_group_id', Enrollment::query()->select('class_group_id')->where('user_id', $user->id)->where('status', '!=', 'cancelled')->whereNotNull('class_group_id')))
            ->when($past,
                fn ($q) => $q->whereRaw("starts_at + (duration_minutes || ' minutes')::interval <= ?", [now()])->orderByDesc('starts_at'),
                fn ($q) => $q->upcoming()->orderBy('starts_at'))
            ->orderBy('id')
            ->cursorPaginate(20);

        return LiveClassResource::collection($classes);
    }

    public function show(Request $request, LiveClass $liveClass): LiveClassResource
    {
        $this->authorizeAttend($request, $liveClass);

        return new LiveClassResource($liveClass->load(['course', 'group', 'teacher', 'account'])->loadCount('attendance'));
    }

    /**
     * Get the link to join. Only works from a few minutes before the start until shortly after the end.
     * Open the returned URL outside the app (system browser or the Zoom/Meet app).
     */
    public function join(Request $request, LiveClass $liveClass, Providers $providers): JsonResponse
    {
        $this->authorizeAttend($request, $liveClass);
        $user = $request->user();

        // Same entitlement as the course's lessons, checked again when the link is handed out.
        if ($denial = $this->live->joinDenial($user, $liveClass)) {
            throw new ApiError($denial, $this->live->joinDenialMessage($denial), 403);
        }

        if (! $liveClass->canJoinNow()) {
            $state = $liveClass->state();
            throw new ApiError("class_{$state}", match ($state) {
                'upcoming' => __('The class has not opened yet. Come back :n minutes before the start.', ['n' => (int) setting('live.join_open_minutes_before', 15)]),
                'ended' => __('This class has ended.'),
                'cancelled' => __('This class was cancelled.'),
                default => __('The meeting link is not ready yet. Try again in a moment.'),
            }, 409, ['opens_at' => $liveClass->opensAt()->toIso8601ZuluString()]);
        }

        $isTeacher = $user->id === $liveClass->teacher_id;
        $url = $liveClass->join_url;
        if ($isTeacher && $liveClass->account) {
            // Never fall back to the student link: it would not let the teacher start the meeting.
            try {
                $url = $providers->for($liveClass->provider)->hostUrl($liveClass->account, $liveClass) ?: throw new \RuntimeException('Empty host link');
            } catch (\Throwable $e) {
                report($e);
                throw new ApiError('host_link_failed', __('Your host link could not be fetched from :provider. Try again in a moment; if it keeps failing, ask the school to check the meeting account.', [
                    'provider' => $liveClass->account->label,
                ]), 502);
            }
        }

        if (! $isTeacher && $liveClass->account) {
            $url = $this->personalLink($providers, $liveClass, $user) ?? $url;
        }

        if (! $isTeacher) {
            LiveAttendance::query()->firstOrCreate(
                ['live_class_id' => $liveClass->id, 'user_id' => $user->id, 'source' => 'join_click'],
                ['name' => $user->name, 'email' => $user->email, 'joined_at' => now()],
            );
        }

        return response()->json(['url' => $url, 'passcode' => $liveClass->passcode, 'provider' => $liveClass->provider]);
    }

    /**
     * The student's own link (security plan S4), made once per class and kept. Null when the
     * service has none (Google Meet, meetings from before): the class's link is used.
     */
    protected function personalLink(Providers $providers, LiveClass $class, User $user): ?string
    {
        $saved = LiveRegistrant::query()->where('live_class_id', $class->id)->where('user_id', $user->id)->first();
        if ($saved && $saved->provider_meeting_id === (string) $class->provider_meeting_id) {
            return $saved->join_url;
        }

        try {
            $personal = $providers->for($class->provider)->personalJoinUrl($class->account, $class, $user);
        } catch (\Throwable $e) {
            report($e);

            throw new ApiError('join_link_failed', __('Your link to the class could not be made. Try again in a moment.'), 502);
        }
        if (! $personal) {
            return null;
        }

        LiveRegistrant::query()->updateOrCreate(
            ['live_class_id' => $class->id, 'user_id' => $user->id],
            ['provider_meeting_id' => (string) $class->provider_meeting_id, 'provider_registrant_id' => $personal[1], 'join_url' => $personal[0]],
        );

        return $personal[0];
    }

    protected function authorizeAttend(Request $request, LiveClass $class): void
    {
        if (! $this->live->canAttend($request->user(), $class) && ! $request->user()->can('courses.manage_all')) {
            throw new ApiError('not_found', __('Not found.'), 404);
        }
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\CourseCardResource;
use App\Http\Resources\V1\LiveClassResource;
use App\Models\Enrollment;
use App\Models\LiveClass;
use App\Services\Learning\Progress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Everything the home screen needs in one call (fewer round trips on phones).
 *
 * @tags Learning
 */
class HomeController extends Controller
{
    public function __construct(protected Progress $progress) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $continue = Enrollment::query()
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->whereHas('course')
            ->with(['course.owner', 'course.cover', 'lastLesson:id,title'])
            ->orderByRaw('last_activity_at DESC NULLS LAST')
            ->limit(4)
            ->get();

        $subscription = $user->currentSubscription();
        $pending = $subscription ? null : $user->subscriptions()->where('status', 'pending')->with('plan')->latest()->first();

        $resume = $this->progress->resumeLessons($continue);

        return response()->json([
            'continue' => $continue->map(fn (Enrollment $e) => [
                'course' => (new CourseCardResource($e->course))->toArray($request),
                'progress_percent' => $e->progress_percent,
                'last_lesson' => $e->last_lesson_id ? ['id' => $e->last_lesson_id, 'title' => $e->lastLesson?->title] : null,
                // Where "Continue" goes: the next lesson to do.
                'resume_lesson' => $resume[$e->course_id] ?? null,
            ]),
            'subscription' => $subscription ? [
                'plan' => $subscription->plan->translate('name'),
                'status' => $subscription->status,
                'paid_until' => $subscription->paid_until->toDateString(),
                'days_left' => (int) today(config('taalim.default_timezone'))->diffInDays($subscription->paid_until, false),
            ] : null,
            'pending_subscription' => $pending ? ['plan' => $pending->plan->translate('name')] : null,
            'next_live_class' => ($next = LiveClass::query()->with(['course', 'group', 'teacher'])
                ->where(fn ($q) => $q->where('teacher_id', $user->id)->orWhereIn('class_group_id', Enrollment::query()->select('class_group_id')
                    ->where('user_id', $user->id)->where('status', '!=', 'cancelled')->whereNotNull('class_group_id')))
                ->upcoming()->orderBy('starts_at')->first()) ? (new LiveClassResource($next))->toArray($request) : null,
            'stats' => [
                'enrolled' => Enrollment::query()->where('user_id', $user->id)->where('status', '!=', 'cancelled')->count(),
                'completed' => Enrollment::query()->where('user_id', $user->id)->where('status', 'completed')->count(),
            ],
        ]);
    }
}

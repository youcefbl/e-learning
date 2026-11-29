<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Exceptions\ApiError;
use App\Http\Controllers\Controller;
use App\Models\ClassGroup;
use App\Models\Enrollment;
use App\Models\LiveAttendance;
use App\Models\LiveClass;
use App\Services\Live\LiveClasses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The teacher's groups and how their students are doing.
 *
 * @tags Teacher · Groups
 */
class GroupController extends Controller
{
    public function __construct(protected LiveClasses $live) {}

    public function index(Request $request): JsonResponse
    {
        $groups = $this->live->groupsFor($request->user())->with('course')
            ->withCount(['enrollments' => fn ($q) => $q->where('status', '!=', 'cancelled')])
            ->withAvg(['enrollments' => fn ($q) => $q->where('status', '!=', 'cancelled')], 'progress_percent')
            ->orderBy('name')->get();

        return response()->json(['data' => $groups->map(fn (ClassGroup $g) => [
            'id' => $g->id,
            'name' => $g->name,
            'course' => ['id' => $g->course->id, 'slug' => $g->course->slug, 'title' => $g->course->translate('title')],
            'students' => $g->enrollments_count,
            'capacity' => $g->capacity,
            'avg_progress' => (int) round((float) $g->enrollments_avg_progress_percent),
        ])]);
    }

    /** Students with progress, last activity and live classes attended, by name, 60 per page (`page`). */
    public function roster(Request $request, ClassGroup $group): JsonResponse
    {
        if (! $this->live->groupsFor($request->user())->whereKey($group->id)->exists()) {
            throw new ApiError('not_found', __('Not found.'), 404);
        }

        $page = Enrollment::query()->where('enrollments.class_group_id', $group->id)->where('enrollments.status', '!=', 'cancelled')
            ->join('users', 'users.id', '=', 'enrollments.user_id')
            ->orderByRaw('lower(users.name)')->orderBy('enrollments.id')
            ->select('enrollments.*')
            ->with('user:id,name,email,phone,avatar_path')
            ->paginate(60);

        $classIds = LiveClass::query()->where('class_group_id', $group->id)->where('status', LiveClass::SCHEDULED)->where('starts_at', '<', now())->pluck('id');
        $userIds = $page->getCollection()->pluck('user_id');
        // Attended = confirmed by the provider's report; join clicks are counted apart.
        $count = fn (string $source) => LiveAttendance::query()->whereIn('live_class_id', $classIds)->whereIn('user_id', $userIds)->where('source', $source)
            ->selectRaw('user_id, count(distinct live_class_id) as n')->groupBy('user_id')->pluck('n', 'user_id');
        $attended = $count('provider');
        $clicked = $count('join_click');

        return response()->json([
            'group' => ['id' => $group->id, 'name' => $group->name, 'course' => $group->course->translate('title')],
            'past_classes' => $classIds->count(),
            'data' => $page->getCollection()->map(fn (Enrollment $e) => [
                'id' => $e->user->id,
                'name' => $e->user->name,
                'email' => $e->user->email,
                'avatar_url' => $e->user->avatarUrl(),
                'progress_percent' => $e->progress_percent,
                'last_activity_at' => $e->last_activity_at?->toIso8601ZuluString(),
                'completed' => $e->completed_at !== null,
                'classes_attended' => (int) ($attended[$e->user_id] ?? 0),
                'classes_clicked' => (int) ($clicked[$e->user_id] ?? 0),
            ])->values(),
            'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }
}

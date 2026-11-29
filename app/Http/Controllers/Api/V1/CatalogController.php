<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CourseLevel;
use App\Exceptions\ApiError;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\CourseCardResource;
use App\Http\Resources\V1\CourseDetailResource;
use App\Models\Course;
use App\Models\User;
use App\Services\Learning\CourseAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Published courses, visible without signing in.
 *
 * @tags Catalog
 */
class CatalogController extends Controller
{
    /**
     * @unauthenticated
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'level' => ['nullable', Rule::enum(CourseLevel::class)],
            'language' => ['nullable', Rule::in(array_keys(config('taalim.locales')))],
            'teacher' => ['nullable', 'integer'],
        ]);

        $courses = Course::query()
            ->published()
            ->with(['owner', 'cover'])
            ->when($data['q'] ?? null, function ($q, $term) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $term).'%';
                $q->where(fn ($q) => $q->whereRaw('title::text ILIKE ?', [$like])->orWhereRaw('summary::text ILIKE ?', [$like]));
            })
            ->when($data['level'] ?? null, fn ($q, $v) => $q->where('level', $v))
            ->when($data['language'] ?? null, fn ($q, $v) => $q->where('language', $v))
            ->when($data['teacher'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->where('owner_id', $v)->orWhereHas('teachers', fn ($t) => $t->whereKey($v))))
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->cursorPaginate(12);

        return CourseCardResource::collection($courses);
    }

    /**
     * Filter values for the catalog: levels, languages, teachers with published courses.
     *
     * @unauthenticated
     */
    public function filters(): JsonResponse
    {
        $teachers = User::query()
            ->whereIn('id', Course::query()->published()->select('owner_id'))
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json([
            'levels' => collect(CourseLevel::cases())->map(fn ($l) => ['value' => $l->value, 'label' => $l->getLabel()]),
            'languages' => collect(config('taalim.locales'))->map(fn ($l, $code) => ['value' => $code, 'label' => $l['name']])->values(),
            'teachers' => $teachers->map(fn ($t) => ['value' => $t->id, 'label' => $t->name]),
        ]);
    }

    /**
     * @unauthenticated
     */
    public function show(Request $request, string $slug): CourseDetailResource
    {
        $course = Course::query()->where('slug', $slug)
            ->with(['owner', 'cover', 'teachers', 'modules.lessons'])
            ->firstOrFail();

        // Not in the catalog (draft, in review, archived): still open to its teachers and reviewers
        // (student-view preview) and to students enrolled before it was archived.
        if (! $course->isPublished()) {
            $user = $request->user('sanctum');
            $access = app(CourseAccess::class);
            if (! $user || ! ($access->canManage($user, $course) || $access->enrollment($user, $course)?->isActive())) {
                throw new ApiError('not_found', __('Not found.'), 404);
            }
        }

        return new CourseDetailResource($course);
    }
}

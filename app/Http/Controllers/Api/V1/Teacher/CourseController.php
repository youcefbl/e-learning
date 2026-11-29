<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Enums\CourseLevel;
use App\Enums\CourseStatus;
use App\Exceptions\ApiError;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\CourseCardResource;
use App\Http\Resources\V1\TeacherCourseResource;
use App\Models\Course;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Courses the signed-in teacher owns or co-teaches.
 *
 * @tags Teacher · Courses
 */
class CourseController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        Gate::authorize('create', Course::class);

        $courses = Course::query()
            ->with(['owner', 'cover'])
            ->when(! $user->can('courses.manage_all'), fn ($q) => $q->where(fn ($q) => $q
                ->where('owner_id', $user->id)
                ->orWhereHas('teachers', fn ($t) => $t->whereKey($user->id))))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->latest('updated_at')
            ->cursorPaginate(20);

        return CourseCardResource::collection($courses);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Course::class);
        $data = $this->validated($request, creating: true);

        $course = DB::transaction(function () use ($data, $request) {
            $course = Course::query()->create($data + ['owner_id' => $request->user()->id, 'status' => CourseStatus::Draft]);
            $course->teachers()->attach($request->user()->id);
            // A first module so the builder isn't empty.
            $course->modules()->create(['title' => __('Module 1'), 'sort' => 0]);

            return $course;
        });

        return (new TeacherCourseResource($this->load($course)))->response()->setStatusCode(201);
    }

    public function show(Course $course): TeacherCourseResource
    {
        Gate::authorize('update', $course);

        return new TeacherCourseResource($this->load($course));
    }

    public function update(Request $request, Course $course): TeacherCourseResource
    {
        Gate::authorize('update', $course);
        $course->update($this->validated($request));

        return new TeacherCourseResource($this->load($course));
    }

    public function destroy(Course $course): Response
    {
        Gate::authorize('delete', $course);
        $course->delete();

        return response()->noContent();
    }

    /** Send a draft for review. Published courses stay live while the teacher edits them. */
    public function submit(Course $course): TeacherCourseResource
    {
        Gate::authorize('update', $course);

        if (! in_array($course->status, [CourseStatus::Draft], true)) {
            throw new ApiError('invalid_status', __('Only drafts can be sent for review.'), 409);
        }

        if ($course->lessons()->count() === 0) {
            throw new ApiError('course_empty', __('Add at least one lesson before sending the course for review.'), 422);
        }

        $course->forceFill(['status' => CourseStatus::Review, 'submitted_at' => now(), 'review_note' => null])->save();
        // Phase 6 notifies reviewers (staff with courses.review).

        return new TeacherCourseResource($this->load($course));
    }

    /** Assign co-teachers by email. */
    public function teachers(Request $request, Course $course): TeacherCourseResource
    {
        Gate::authorize('update', $course);
        $data = $request->validate(['emails' => ['present', 'array', 'max:10'], 'emails.*' => ['email']]);

        $ids = User::query()->whereIn('email', array_map('mb_strtolower', $data['emails']))->role(User::ROLE_TEACHER)->pluck('id');
        $course->teachers()->sync($ids->push($course->owner_id)->unique()->all());

        return new TeacherCourseResource($this->load($course));
    }

    protected function load(Course $course): Course
    {
        return $course->fresh(['cover', 'modules.lessons.video', 'modules.lessons.pdf', 'modules.lessons.resources.media']);
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request, bool $creating = false): array
    {
        $locales = array_keys(config('taalim.locales'));
        $required = $creating ? 'required' : 'sometimes';

        $data = $request->validate([
            'title' => [$required, 'array'],
            'title.*' => ['nullable', 'string', 'max:160'],
            'summary' => ['sometimes', 'array'],
            'summary.*' => ['nullable', 'string', 'max:300'],
            'description' => ['sometimes', 'array'],
            'description.*' => ['nullable', 'string', 'max:20000'],
            'outcomes' => ['sometimes', 'array'],
            'outcomes.*' => ['array', 'max:12'],
            'outcomes.*.*' => ['nullable', 'string', 'max:200'],
            'level' => ['sometimes', Rule::enum(CourseLevel::class)],
            'language' => [$creating ? 'required' : 'sometimes', Rule::in($locales)],
            'cover_media_id' => ['sometimes', 'nullable', Rule::exists('media', 'id')->where('kind', 'image')->where('owner_id', $request->user()->id)],
        ]);

        foreach (['title', 'summary', 'description', 'outcomes'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = collect($data[$field])->only($locales)->all();
            }
        }

        // The title must exist in the course language.
        $language = $data['language'] ?? $request->route('course')?->language;
        if (isset($data['title']) && blank($data['title'][$language] ?? null)) {
            throw ValidationException::withMessages(["title.{$language}" => __('Give the course a title in its own language.')]);
        }

        return $data;
    }
}

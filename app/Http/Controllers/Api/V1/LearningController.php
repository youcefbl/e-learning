<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiError;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\CourseCardResource;
use App\Models\ContentAccess;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonResource;
use App\Models\Media;
use App\Models\Module;
use App\Models\User;
use App\Services\Learning\CourseAccess;
use App\Services\Learning\Progress;
use App\Services\Security\ContentGuard;
use App\Services\Security\PdfStamper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Enrollment, the course outline with progress, lessons and downloads.
 *
 * @tags Learning
 */
class LearningController extends Controller
{
    public function __construct(
        protected CourseAccess $access,
        protected Progress $progress,
        protected ContentGuard $guard,
        protected PdfStamper $stamper,
    ) {}

    /** Join a course covered by the current subscription. */
    public function enroll(Request $request, Course $course): JsonResponse
    {
        $user = $request->user();
        $existing = $this->access->enrollment($user, $course);

        if ($existing?->isActive()) {
            return response()->json($this->enrollmentJson($existing));
        }
        if (! $this->access->canEnroll($user, $course)) {
            throw new ApiError('subscription_required', __('Your subscription does not include this course. Ask the school office.'), 403);
        }

        $enrollment = Enrollment::query()->updateOrCreate(
            ['user_id' => $user->id, 'course_id' => $course->id],
            ['status' => 'active', 'source' => Enrollment::SOURCE_SUBSCRIPTION],
        );

        return response()->json($this->enrollmentJson($enrollment), 201);
    }

    /** Courses the student is enrolled in, most recently used first. */
    public function myCourses(Request $request): JsonResponse
    {
        $enrollments = Enrollment::query()
            ->where('user_id', $request->user()->id)
            ->where('status', '!=', 'cancelled')
            ->whereHas('course')
            ->with(['course.owner', 'course.cover', 'lastLesson:id,title'])
            ->orderByRaw('last_activity_at DESC NULLS LAST')
            ->orderByDesc('id')
            ->cursorPaginate(20);

        $resume = $this->progress->resumeLessons($enrollments->items());

        return response()->json([
            'data' => collect($enrollments->items())->map(fn (Enrollment $e) => [
                'course' => (new CourseCardResource($e->course))->toArray($request),
                ...$this->enrollmentJson($e, $resume),
                'can_learn' => $this->access->canLearn($request->user(), $e->course),
            ]),
            'meta' => ['next_cursor' => $enrollments->nextCursor()?->encode()],
        ]);
    }

    /** Outline with per-lesson progress and access state. */
    public function outline(Request $request, string $slug): JsonResponse
    {
        $user = $request->user();
        $course = Course::query()->where('slug', $slug)->with(['modules.lessons:id,module_id,course_id,title,type,duration_seconds,is_preview,sort,video_media_id'])->firstOrFail();

        if (! $this->access->canSee($user, $course)) {
            throw new ApiError('not_found', __('Not found.'), 404);
        }

        $canLearn = $this->access->canLearn($user, $course);
        $progress = $this->progress->forCourse($user, $course->id);
        $enrollment = $this->access->enrollment($user, $course);

        return response()->json([
            'course' => ['id' => $course->id, 'slug' => $course->slug, 'title' => $course->translate('title'), 'language' => $course->language],
            'access' => [
                'can_learn' => $canLearn,
                'can_enroll' => ! $enrollment?->isActive() && $this->access->canEnroll($user, $course),
                'reason' => $this->access->denialReason($user, $course),
                'is_teacher' => $this->access->canManage($user, $course),
            ],
            'enrollment' => $enrollment ? $this->enrollmentJson($enrollment) : null,
            'modules' => $course->modules->map(fn (Module $m) => [
                'id' => $m->id,
                'title' => $m->title,
                'lessons' => $m->lessons->map(fn (Lesson $l) => [
                    'id' => $l->id,
                    'title' => $l->title,
                    'type' => $l->type->value,
                    'has_video' => $l->video_media_id !== null,
                    'duration_seconds' => $l->duration_seconds,
                    'is_preview' => $l->is_preview,
                    'locked' => ! $canLearn && ! $l->is_preview,
                    'completed' => $progress[$l->id]['completed'] ?? false,
                    'position_seconds' => $progress[$l->id]['position_seconds'] ?? 0,
                ])->values(),
            ])->values(),
        ]);
    }

    /**
     * A lesson's content. The video link is signed and works for 10 minutes: ask again when it
     * stops playing. The PDF has no link here: `GET /lessons/{lesson}/pdf` gives the student's
     * own stamped copy. `watermark` is the line the player shows over the video.
     *
     * Students are limited in how many different lessons and videos they open per hour (429
     * `content_limit`), and the office can pause an account's access (403 `content_frozen`).
     */
    public function lesson(Request $request, Lesson $lesson): JsonResponse
    {
        $user = $request->user();
        $lesson->load(['course', 'module', 'video', 'pdf', 'resources.media']);

        if (! $this->access->canViewLesson($user, $lesson)) {
            throw new ApiError($this->access->denialReason($user, $lesson->course) ?? 'forbidden', __('This lesson is part of a course you have not joined.'), 403);
        }

        $this->guard->open($user, $request, ContentAccess::LESSON, $lesson);
        $video = $lesson->video?->isReady() ? $lesson->video : null;
        if ($video) {
            $this->guard->open($user, $request, ContentAccess::VIDEO, $lesson, $video);
        }

        $ordered = Lesson::query()->where('lessons.course_id', $lesson->course_id)
            ->join('modules', 'modules.id', '=', 'lessons.module_id')
            ->orderBy('modules.sort')->orderBy('modules.id')->orderBy('lessons.sort')->orderBy('lessons.id')
            ->pluck('lessons.id')->values();
        $index = $ordered->search($lesson->id);
        $progress = $this->progress->forCourse($user, $lesson->course_id)[$lesson->id] ?? ['position_seconds' => 0, 'completed' => false];

        return response()->json([
            'id' => $lesson->id,
            'title' => $lesson->title,
            'type' => $lesson->type->value,
            'body' => $lesson->body,
            'transcript' => $lesson->transcript,
            'duration_seconds' => $lesson->duration_seconds,
            'is_preview' => $lesson->is_preview,
            'video' => $video ? ['url' => $video->url(10), 'mime' => $video->mime, 'expires_in' => 600] : null,
            'pdf' => $lesson->pdf?->isReady() ? ['name' => $lesson->pdf->original_name, 'size' => $lesson->pdf->size, 'view_only' => $lesson->pdf_view_only] : null,
            'watermark' => $video ? $this->watermark($user) : null,
            'resources' => $lesson->resources->map(fn (LessonResource $r) => [
                'id' => $r->id, 'title' => $r->title, 'size' => $r->media->size, 'mime' => $r->media->mime,
            ])->values(),
            'module' => ['id' => $lesson->module->id, 'title' => $lesson->module->title],
            'course' => ['id' => $lesson->course->id, 'slug' => $lesson->course->slug, 'title' => $lesson->course->translate('title'), 'language' => $lesson->course->language],
            'prev_id' => $index > 0 ? $ordered[$index - 1] : null,
            'next_id' => $index !== false && $index < $ordered->count() - 1 ? $ordered[$index + 1] : null,
            'position' => ['index' => $index === false ? null : $index + 1, 'total' => $ordered->count()],
            'progress' => $progress,
        ]);
    }

    /** Save the video position and/or mark the lesson done. Safe to repeat. */
    public function saveProgress(Request $request, Lesson $lesson): JsonResponse
    {
        $data = $request->validate([
            'position_seconds' => ['nullable', 'integer', 'min:0'],
            'completed' => ['sometimes', 'boolean'],
        ]);
        $lesson->load('course');

        if (! $this->access->canViewLesson($request->user(), $lesson)) {
            throw new ApiError('forbidden', __('You are not allowed to do this.'), 403);
        }

        $row = $this->progress->record($request->user(), $lesson, $data['position_seconds'] ?? null, (bool) ($data['completed'] ?? false));
        $enrollment = $this->access->enrollment($request->user(), $lesson->course)?->fresh();

        return response()->json([
            'position_seconds' => $row->position_seconds,
            'completed' => $row->completed_at !== null,
            'course_progress' => $enrollment?->progress_percent,
        ]);
    }

    /** The lesson's PDF: a 2-minute link to the student's own stamped copy. Open it right away. */
    public function pdf(Request $request, Lesson $lesson): JsonResponse
    {
        $user = $request->user();
        $lesson->load(['course', 'pdf']);
        if (! $this->access->canViewLesson($user, $lesson)) {
            throw new ApiError('forbidden', __('You are not allowed to do this.'), 403);
        }
        if (! $lesson->pdf?->isReady()) {
            throw new ApiError('not_found', __('Not found.'), 404);
        }

        $this->guard->open($user, $request, ContentAccess::PDF, $lesson, $lesson->pdf);

        return response()->json([
            'url' => $this->fileUrl($user, $lesson->pdf, download: false),
            'name' => $lesson->pdf->original_name,
            'expires_in' => 120,
            // Read it in the app's viewer (no download button) when the teacher chose so.
            'view_only' => $lesson->pdf_view_only,
        ]);
    }

    /** A 2-minute link to download a lesson file. PDFs are the student's own stamped copy. */
    public function download(Request $request, LessonResource $resource): JsonResponse
    {
        $resource->load(['lesson.course', 'media']);
        if (! $this->access->canViewLesson($request->user(), $resource->lesson)) {
            throw new ApiError('forbidden', __('You are not allowed to do this.'), 403);
        }

        $this->guard->open($request->user(), $request, ContentAccess::DOWNLOAD, $resource->lesson, $resource->media);

        return response()->json(['url' => $this->fileUrl($request->user(), $resource->media, download: true), 'name' => $resource->media->original_name, 'expires_in' => 120]);
    }

    /** Stamped copy for students; the original for teachers and staff, or if stamping failed. */
    protected function fileUrl(User $user, Media $media, bool $download): string
    {
        if ($media->mime === 'application/pdf' && ! $this->guard->isExempt($user)) {
            try {
                return $this->stamper->url($user, $media, 2, $download);
            } catch (\RuntimeException $e) {
                // A file qpdf can't read (for example password-protected): don't lock the student out.
                report($e);
            }
        }

        return $media->url(2, download: $download);
    }

    /** "Name · ****1234 · REF": shown moving over the video, so a screen recording names its account. */
    protected function watermark(User $user): string
    {
        $phone = preg_replace('/\D/', '', (string) $user->phone);

        return implode(' · ', array_filter([$user->name, $phone ? '••'.substr($phone, -4) : null, $user->refCode()]));
    }

    /** @return array<string, mixed> */
    protected function enrollmentJson(Enrollment $e, ?array $resume = null): array
    {
        $e->loadMissing('lastLesson:id,title');
        $resume ??= $this->progress->resumeLessons([$e]);

        return [
            'status' => $e->status,
            'source' => $e->source,
            'progress_percent' => $e->progress_percent,
            'last_lesson' => $e->last_lesson_id ? ['id' => $e->last_lesson_id, 'title' => $e->lastLesson?->title] : null,
            // Where "Continue" goes: the last lesson, or the next one not completed once it is done.
            'resume_lesson' => $resume[$e->course_id] ?? null,
            'last_activity_at' => $e->last_activity_at?->toIso8601String(),
            'completed_at' => $e->completed_at?->toIso8601String(),
        ];
    }
}

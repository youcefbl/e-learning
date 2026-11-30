<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Enums\LessonType;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\TeacherLessonResource;
use App\Models\Lesson;
use App\Models\LessonResource;
use App\Models\Media;
use App\Models\Module;
use App\Services\Content\HtmlCleaner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * @tags Teacher · Courses
 */
class LessonController extends Controller
{
    public function __construct(protected HtmlCleaner $cleaner) {}

    public function store(Request $request, Module $module): JsonResponse
    {
        Gate::authorize('update', $module->course);
        $data = $this->validated($request, creating: true);

        $lesson = $module->lessons()->create($data + [
            'course_id' => $module->course_id,
            'sort' => (int) $module->lessons()->max('sort') + 1,
        ]);

        return (new TeacherLessonResource($lesson->fresh(['video', 'pdf', 'resources.media'])))->response()->setStatusCode(201);
    }

    public function show(Lesson $lesson): TeacherLessonResource
    {
        Gate::authorize('update', $lesson->course);

        return new TeacherLessonResource($lesson->load(['video', 'pdf', 'resources.media']));
    }

    /** Called by the editor's autosave as well as on explicit save. */
    public function update(Request $request, Lesson $lesson): TeacherLessonResource
    {
        Gate::authorize('update', $lesson->course);
        $lesson->update($this->validated($request));

        return new TeacherLessonResource($lesson->fresh(['video', 'pdf', 'resources.media']));
    }

    public function destroy(Lesson $lesson): Response
    {
        Gate::authorize('update', $lesson->course);
        $lesson->delete();

        return response()->noContent();
    }

    public function addResource(Request $request, Lesson $lesson): TeacherLessonResource
    {
        Gate::authorize('update', $lesson->course);
        $data = $request->validate([
            'media_id' => ['required', Rule::exists('media', 'id')->where('owner_id', $request->user()->id)->where('status', 'ready')],
            'title' => ['nullable', 'string', 'max:160'],
        ]);

        $media = Media::query()->findOrFail($data['media_id']);
        $lesson->resources()->create([
            'media_id' => $media->id,
            'title' => ($data['title'] ?? null) ?: $media->original_name,
            'sort' => (int) $lesson->resources()->max('sort') + 1,
        ]);

        return new TeacherLessonResource($lesson->fresh(['video', 'pdf', 'resources.media']));
    }

    public function removeResource(LessonResource $resource): Response
    {
        Gate::authorize('update', $resource->lesson->course);
        $resource->delete();

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    protected function validated(Request $request, bool $creating = false): array
    {
        $owner = $request->user()->id;
        $media = fn (string $kind) => ['sometimes', 'nullable', Rule::exists('media', 'id')->where('kind', $kind)->where('owner_id', $owner)];

        $data = $request->validate([
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'max:160'],
            'type' => ['sometimes', Rule::enum(LessonType::class)],
            'body' => ['sometimes', 'nullable', 'string', 'max:200000'],
            'transcript' => ['sometimes', 'nullable', 'string', 'max:100000'],
            'video_media_id' => $media('video'),
            'pdf_media_id' => $media('pdf'),
            'duration_seconds' => ['sometimes', 'integer', 'min:0', 'max:86400'],
            'is_preview' => ['sometimes', 'boolean'],
            // Students read the PDF only in the app's viewer, without a download button.
            'pdf_view_only' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('body', $data)) {
            $data['body'] = $this->cleaner->clean($data['body']);
        }

        return $data;
    }
}

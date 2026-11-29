<?php

namespace App\Http\Controllers\Api\V1\Teacher;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Module;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * @tags Teacher · Courses
 */
class ModuleController extends Controller
{
    public function store(Request $request, Course $course): JsonResponse
    {
        Gate::authorize('update', $course);
        $data = $request->validate(['title' => ['required', 'string', 'max:160']]);

        $module = $course->modules()->create($data + ['sort' => (int) $course->modules()->max('sort') + 1]);

        return response()->json(['id' => $module->id, 'title' => $module->title, 'sort' => $module->sort, 'lessons' => []], 201);
    }

    public function update(Request $request, Module $module): JsonResponse
    {
        Gate::authorize('update', $module->course);
        $module->update($request->validate(['title' => ['required', 'string', 'max:160']]));

        return response()->json(['id' => $module->id, 'title' => $module->title]);
    }

    /** Deleting a module deletes its lessons. */
    public function destroy(Module $module): Response
    {
        Gate::authorize('update', $module->course);
        $course = $module->course;
        $module->delete();
        $course->refreshTotals();

        return response()->noContent();
    }

    /**
     * Save the order of modules and lessons after drag and drop.
     * Body: {modules: [{id, lessons: [lessonId, ...]}, ...]}. Lessons may move between modules.
     */
    public function reorder(Request $request, Course $course): Response
    {
        Gate::authorize('update', $course);
        $data = $request->validate([
            'modules' => ['required', 'array'],
            'modules.*.id' => ['required', 'integer'],
            'modules.*.lessons' => ['present', 'array'],
            'modules.*.lessons.*' => ['integer'],
        ]);

        $moduleIds = collect($data['modules'])->pluck('id');
        $lessonIds = collect($data['modules'])->pluck('lessons')->flatten();

        $ownModules = $course->modules()->pluck('id');
        $ownLessons = $course->lessons()->pluck('id');
        if ($moduleIds->diff($ownModules)->isNotEmpty() || $lessonIds->diff($ownLessons)->isNotEmpty()
            || $ownModules->count() !== $moduleIds->unique()->count() || $ownLessons->count() !== $lessonIds->unique()->count()) {
            throw ValidationException::withMessages(['modules' => __('The order sent does not match the course. Reload and try again.')]);
        }

        DB::transaction(function () use ($data) {
            foreach ($data['modules'] as $mi => $m) {
                Module::query()->whereKey($m['id'])->update(['sort' => $mi]);
                foreach ($m['lessons'] as $li => $lessonId) {
                    Lesson::query()->whereKey($lessonId)->update(['module_id' => $m['id'], 'sort' => $li]);
                }
            }
        });

        return response()->noContent();
    }
}

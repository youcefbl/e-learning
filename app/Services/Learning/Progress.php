<?php

namespace App\Services\Learning;

use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Saves where a student is in a lesson and keeps the course percentage up to date.
 * Calls are idempotent: the app may send the same position several times or offline
 * updates out of order; a completed lesson stays completed.
 */
class Progress
{
    /**
     * Video players save the position every few seconds, so the common case is cheap: one upsert
     * (safe when two first saves arrive together) and a light touch of the enrollment. The course
     * percentage is recounted, under a lock, only when the lesson becomes completed.
     */
    public function record(User $user, Lesson $lesson, ?int $position, bool $completed): LessonProgress
    {
        $wasCompleted = LessonProgress::query()->where('user_id', $user->id)->where('lesson_id', $lesson->id)->whereNotNull('completed_at')->exists();
        $now = now();
        $position = $position !== null ? max(0, min($position, 86400)) : null;

        // Position: the latest save wins (null keeps it); completed_at never goes back.
        $upsert = fn () => DB::statement(<<<'SQL'
            insert into lesson_progress (user_id, lesson_id, course_id, position_seconds, completed_at, created_at, updated_at)
            values (?, ?, ?, ?, ?, ?, ?)
            on conflict (user_id, lesson_id) do update set
                position_seconds = coalesce(?, lesson_progress.position_seconds),
                completed_at = coalesce(lesson_progress.completed_at, excluded.completed_at),
                updated_at = excluded.updated_at
            SQL, [$user->id, $lesson->id, $lesson->course_id, $position ?? 0, $completed ? $now : null, $now, $now, $position]);

        if ($completed && ! $wasCompleted) {
            // Completion and course percentage commit together: if the percentage can't be saved,
            // the completion isn't either, so a retry does both.
            DB::transaction(function () use ($upsert, $user, $lesson) {
                $upsert();
                $this->refreshEnrollment($user, $lesson);
            });
        } else {
            $upsert();
            Enrollment::query()->where('user_id', $user->id)->where('course_id', $lesson->course_id)
                ->update(['last_lesson_id' => $lesson->id, 'last_activity_at' => $now]);
        }

        return LessonProgress::query()->where('user_id', $user->id)->where('lesson_id', $lesson->id)->firstOrFail();
    }

    public function refreshEnrollment(User $user, Lesson $lesson): void
    {
        $enrollment = Enrollment::query()->where('user_id', $user->id)->where('course_id', $lesson->course_id)->lockForUpdate()->first();
        if (! $enrollment) {
            return; // teachers previewing, or free preview without enrollment
        }

        $total = Lesson::query()->where('course_id', $lesson->course_id)->count();
        $done = LessonProgress::query()->where('user_id', $user->id)->where('course_id', $lesson->course_id)
            ->whereNotNull('completed_at')
            ->whereIn('lesson_id', Lesson::query()->select('id')->where('course_id', $lesson->course_id))
            ->count();
        $percent = $total ? (int) floor($done * 100 / $total) : 0;

        $enrollment->fill([
            'last_lesson_id' => $lesson->id,
            'last_activity_at' => now(),
            'progress_percent' => $percent,
        ]);
        if ($percent === 100 && ! $enrollment->completed_at) {
            $enrollment->fill(['completed_at' => now(), 'status' => 'completed']);
        }
        $enrollment->save();
    }

    /** @return array<int, array{position_seconds: int, completed: bool}> keyed by lesson id */
    public function forCourse(User $user, int $courseId): array
    {
        return LessonProgress::query()->where('user_id', $user->id)->where('course_id', $courseId)->get()
            ->mapWithKeys(fn (LessonProgress $p) => [$p->lesson_id => ['position_seconds' => $p->position_seconds, 'completed' => $p->completed_at !== null]])
            ->all();
    }

    /**
     * Where "Continue" should take the student in each course: the last lesson they were on,
     * or, once that one is completed, the next lesson not yet completed (in course order).
     * Two queries for any number of enrollments.
     *
     * @param  iterable<Enrollment>  $enrollments
     * @return array<int, array{id: int, title: string}|null> keyed by course id
     */
    public function resumeLessons(iterable $enrollments): array
    {
        $enrollments = Collection::make($enrollments);
        if ($enrollments->isEmpty()) {
            return [];
        }
        $courseIds = $enrollments->pluck('course_id')->unique()->all();

        $lessons = Lesson::query()
            ->join('modules', 'modules.id', '=', 'lessons.module_id')
            ->whereIn('lessons.course_id', $courseIds)
            ->orderBy('modules.sort')->orderBy('modules.id')->orderBy('lessons.sort')->orderBy('lessons.id')
            ->get(['lessons.id', 'lessons.course_id', 'lessons.title'])
            ->groupBy('course_id');

        $completed = LessonProgress::query()
            ->whereIn('user_id', $enrollments->pluck('user_id')->unique()->all())
            ->whereIn('course_id', $courseIds)
            ->whereNotNull('completed_at')
            ->get(['user_id', 'lesson_id'])
            ->groupBy('user_id')
            ->map(fn ($rows) => $rows->pluck('lesson_id')->flip());

        $result = [];
        foreach ($enrollments as $e) {
            $list = $lessons->get($e->course_id, collect())->values();
            $done = $completed->get($e->user_id, collect());
            $isDone = fn (Lesson $l) => $done->has($l->id);
            $at = $list->search(fn (Lesson $l) => $l->id === $e->last_lesson_id);

            $pick = match (true) {
                $at === false => $list->first(fn (Lesson $l) => ! $isDone($l)) ?? $list->first(),
                ! $isDone($list[$at]) => $list[$at],
                default => $list->slice($at + 1)->first(fn (Lesson $l) => ! $isDone($l))
                    ?? $list->first(fn (Lesson $l) => ! $isDone($l))
                    ?? $list[$at],
            };
            $result[$e->course_id] = $pick ? ['id' => $pick->id, 'title' => $pick->title] : null;
        }

        return $result;
    }
}

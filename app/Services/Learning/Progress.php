<?php

namespace App\Services\Learning;

use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\LessonProgress;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Saves where a student is in a lesson and keeps the course percentage up to date.
 * Calls are idempotent: the app may send the same position several times or offline
 * updates out of order; a completed lesson stays completed.
 */
class Progress
{
    public function record(User $user, Lesson $lesson, ?int $position, bool $completed): LessonProgress
    {
        return DB::transaction(function () use ($user, $lesson, $position, $completed) {
            $row = LessonProgress::query()->firstOrNew(['user_id' => $user->id, 'lesson_id' => $lesson->id], ['course_id' => $lesson->course_id]);

            if ($position !== null) {
                $row->position_seconds = max(0, min($position, 86400));
            }
            if ($completed && ! $row->completed_at) {
                $row->completed_at = now();
            }
            $row->save();

            $this->refreshEnrollment($user, $lesson);

            return $row;
        });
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
}

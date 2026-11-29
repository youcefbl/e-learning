<?php

namespace App\Http\Resources\V1;

use App\Models\LiveClass;
use App\Services\Live\LiveClasses;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin LiveClass */
class LiveClassResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isTeacher = $request->user()?->id === $this->teacher_id || $request->user()?->can('courses.manage_all');
        $denial = $request->user() ? app(LiveClasses::class)->joinDenial($request->user(), $this->resource) : 'not_in_group';

        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'provider' => $this->provider,
            'starts_at' => $this->starts_at->toIso8601ZuluString(),
            'ends_at' => $this->endsAt()->toIso8601ZuluString(),
            'opens_at' => $this->opensAt()->toIso8601ZuluString(),
            'duration_minutes' => $this->duration_minutes,
            'state' => $this->state(),
            'can_join' => $this->canJoinNow() && $denial === null,
            // Why the student can't join (the schedule stays visible): not_in_group, subscription_required, subscription_expired.
            'access' => $denial,
            'cancel_reason' => $this->cancel_reason,
            'course' => $this->whenLoaded('course', fn () => ['id' => $this->course->id, 'slug' => $this->course->slug, 'title' => $this->course->translate('title')]),
            'group' => $this->whenLoaded('group', fn () => ['id' => $this->group->id, 'name' => $this->group->name]),
            'teacher' => $this->whenLoaded('teacher', fn () => ['id' => $this->teacher->id, 'name' => $this->teacher->name]),
            'is_teacher' => $isTeacher,
            'sync' => $this->when($isTeacher, fn () => [
                'state' => $this->sync_state,
                'error' => $this->last_error,
                'account' => $this->account?->label,
                // Seats the meeting account allows, and who will need one (students + the host).
                'capacity' => $this->account?->capacity,
                // Only on the class page (one query), not for every class of a list.
                'participants' => $request->routeIs('api.v1.live.show') && $this->relationLoaded('group') ? $this->group->enrollments()->where('status', '!=', 'cancelled')->count() + 1 : null,
            ]),
            'attendance_count' => $this->when($isTeacher && isset($this->attendance_count), fn () => $this->attendance_count),
        ];
    }
}

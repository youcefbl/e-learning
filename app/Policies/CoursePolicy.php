<?php

namespace App\Policies;

use App\Enums\CourseStatus;
use App\Models\Course;
use App\Models\User;

class CoursePolicy
{
    /** Back office list (admins and staff with review or manage rights). */
    public function viewAny(User $user): bool
    {
        return $user->can('courses.review') || $user->can('courses.manage_all');
    }

    public function view(User $user, Course $course): bool
    {
        return $this->viewAny($user) || $course->isEditableBy($user);
    }

    public function create(User $user): bool
    {
        return $user->can('courses.create') || $user->can('courses.manage_all');
    }

    public function update(User $user, Course $course): bool
    {
        return $user->is_active && $course->isEditableBy($user);
    }

    /** Teachers delete their own drafts; published courses are archived instead. */
    public function delete(User $user, Course $course): bool
    {
        return $user->can('courses.manage_all')
            || ($course->owner_id === $user->id && $course->status === CourseStatus::Draft);
    }

    public function review(User $user, Course $course): bool
    {
        return $user->can('courses.review');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('courses.manage_all');
    }

    public function restore(User $user, Course $course): bool
    {
        return $user->can('courses.manage_all');
    }

    public function forceDelete(User $user, Course $course): bool
    {
        return false;
    }
}

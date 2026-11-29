<?php

namespace App\Policies;

use App\Models\Enrollment;
use App\Models\User;

class EnrollmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('enrollments.manage');
    }

    public function view(User $user, Enrollment $record): bool
    {
        return $user->can('enrollments.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('enrollments.manage');
    }

    public function update(User $user, Enrollment $record): bool
    {
        return $user->can('enrollments.manage');
    }

    public function delete(User $user, Enrollment $record): bool
    {
        return $user->can('enrollments.manage');
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

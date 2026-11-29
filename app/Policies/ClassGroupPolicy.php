<?php

namespace App\Policies;

use App\Models\ClassGroup;
use App\Models\User;

class ClassGroupPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('groups.manage');
    }

    public function view(User $user, ClassGroup $record): bool
    {
        return $user->can('groups.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('groups.manage');
    }

    public function update(User $user, ClassGroup $record): bool
    {
        return $user->can('groups.manage');
    }

    public function delete(User $user, ClassGroup $record): bool
    {
        return $user->can('groups.manage') && ! $record->enrollments()->exists();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

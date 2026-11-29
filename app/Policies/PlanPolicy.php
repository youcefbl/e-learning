<?php

namespace App\Policies;

use App\Models\Plan;
use App\Models\User;

class PlanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('plans.manage');
    }

    public function view(User $user, Plan $record): bool
    {
        return $user->can('plans.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('plans.manage');
    }

    public function update(User $user, Plan $record): bool
    {
        return $user->can('plans.manage');
    }

    public function delete(User $user, Plan $record): bool
    {
        return $user->can('plans.manage') && ! $record->subscriptions()->exists();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

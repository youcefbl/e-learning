<?php

namespace App\Policies;

use App\Models\User;
use Spatie\Permission\Models\Role;

class RolePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('roles.manage');
    }

    public function view(User $user, Role $role): bool
    {
        return $user->can('roles.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('roles.manage');
    }

    /** The admin role always has every permission, so there is nothing to edit. */
    public function update(User $user, Role $role): bool
    {
        return $user->can('roles.manage') && $role->name !== User::ROLE_ADMIN;
    }

    public function delete(User $user, Role $role): bool
    {
        return $user->can('roles.manage')
            && ! in_array($role->name, array_keys(config('taalim.roles')), true)
            && ! $role->users()->exists();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

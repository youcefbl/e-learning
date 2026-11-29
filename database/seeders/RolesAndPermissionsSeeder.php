<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates every permission in config('taalim.permissions') and the default roles.
 * Re-running adds new permissions but never removes ones an admin granted,
 * so it is safe to run on every deploy.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (config('taalim.permissions') as $name) {
            Permission::findOrCreate($name, 'web');
        }

        foreach (config('taalim.roles') as $roleName => $permissions) {
            $role = Role::findOrCreate($roleName, 'web');

            if ($role->wasRecentlyCreated) {
                $role->syncPermissions($permissions === '*' ? config('taalim.permissions') : $permissions);
            } elseif ($permissions === '*') {
                $role->syncPermissions(config('taalim.permissions'));
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

<?php

namespace App\Filament\Resources\Roles\Pages;

use Illuminate\Support\Arr;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/** Moves the grouped checkbox state in and out of the role's permissions. */
trait SyncsRolePermissions
{
    protected array $selectedPermissions = [];

    protected function pullPermissions(array $data): array
    {
        $allowed = config('taalim.permissions');
        $this->selectedPermissions = array_values(array_intersect(
            Arr::flatten($data['permission_groups'] ?? []),
            $allowed,
        ));
        unset($data['permission_groups']);

        return $data;
    }

    protected function pushPermissions(Role $role): void
    {
        $role->syncPermissions($this->selectedPermissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function permissionGroupsFor(Role $role): array
    {
        $current = $role->permissions->pluck('name')->all();

        return collect(config('taalim.permissions'))
            ->filter(fn ($p) => in_array($p, $current, true))
            ->groupBy(fn ($p) => explode('.', $p)[0])
            ->map->values()
            ->all();
    }
}

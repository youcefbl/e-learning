<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Safe on every deploy: roles, permissions. The first admin comes from `php artisan taalim:create-admin`. */
class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);
    }
}

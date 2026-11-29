<?php

use App\Filament\Pages\ManageSettings;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

it('lets only admins and staff open the admin', function (string $role, int $status) {
    $this->actingAs(userWithRole($role))->get('/admin')->assertStatus($status);
})->with([
    ['admin', 200],
    ['staff', 200],
    ['teacher', 403],
    ['student', 403],
]);

it('hides user and settings management from staff', function () {
    $this->actingAs(userWithRole(User::ROLE_STAFF));

    $this->get(UserResource::getUrl())->assertForbidden();
    $this->get(RoleResource::getUrl())->assertForbidden();
    $this->get(ManageSettings::getUrl())->assertForbidden();
});

it('lets an admin create a teacher', function () {
    $this->actingAs(userWithRole(User::ROLE_ADMIN));

    Livewire::test(CreateUser::class)
        ->fillForm([
            'name' => 'Prof', 'email' => 'prof@test.dz', 'password' => 'longpassword1', 'locale' => 'ar',
            'roles' => [Role::findByName('teacher')->id], 'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(User::query()->where('email', 'prof@test.dz')->first()->hasRole('teacher'))->toBeTrue();
});

it('saves settings and logs the change', function () {
    $admin = userWithRole(User::ROLE_ADMIN);
    $this->actingAs($admin);

    Livewire::test(ManageSettings::class)
        ->fillForm(['site' => ['name' => 'École Test', 'default_locale' => 'fr', 'locales' => ['ar']], 'registration' => ['open' => false]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(setting('site.name'))->toBe('École Test')
        ->and(setting('registration.open'))->toBeFalse()
        ->and(setting('site.locales'))->toContain('fr');
    $this->assertDatabaseHas('activity_log', ['description' => 'settings.updated', 'causer_id' => $admin->id]);
});

it('creates the first admin from the command line', function () {
    $this->artisan('taalim:create-admin', ['--email' => 'boss@test.dz', '--name' => 'Boss'])
        ->expectsQuestion('Password (at least 10 characters)', 'verylongpass')
        ->assertSuccessful();

    expect(User::query()->where('email', 'boss@test.dz')->first()->hasRole('admin'))->toBeTrue();
});

it('requires two-step verification set-up in the back office when configured', function () {
    // Filament registers its set-up page at boot, so check a separately booted app.
    $routes = fn (string $flag) => collect(json_decode(Process::env(['REQUIRE_BACK_OFFICE_2FA' => $flag, 'APP_ENV' => 'local'])
        ->run('php artisan route:list --path=admin --json')->throw()->output(), true))->pluck('uri');

    expect($routes('true'))->toContain('admin/multi-factor-authentication/set-up')
        ->and($routes('false'))->not->toContain('admin/multi-factor-authentication/set-up');
});

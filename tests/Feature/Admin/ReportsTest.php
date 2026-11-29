<?php

use App\Filament\Pages\Reports;
use App\Filament\Widgets\KpiOverview;
use App\Filament\Widgets\RevenueChart;
use App\Models\User;
use App\Services\Subscriptions\Subscriptions;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Notification::fake();
    $sub = app(Subscriptions::class)->create(userWithRole('student'), plan(['price' => 6500]));
    app(Subscriptions::class)->recordPayment($sub, ['amount' => 6500, 'method' => 'cash']);
});

it('shows the dashboard with KPIs and the revenue chart', function () {
    $this->actingAs(userWithRole(User::ROLE_ADMIN));

    $this->get('/admin')->assertOk();
    Livewire::test(KpiOverview::class)->assertSee('6 500 DA');
    Livewire::test(RevenueChart::class)->assertOk();
});

it('reports payments by method and plan and exports CSV', function () {
    $this->actingAs(userWithRole(User::ROLE_STAFF));

    $page = Livewire::test(Reports::class)->assertOk()->assertSee('6 500 DA');
    expect($page->instance()->paymentsByMethod()[0]['total'])->toBe(6500);

    $page->callAction('csvPayments')->assertFileDownloaded();
});

it('hides money from roles without payments.view', function () {
    $role = Role::findOrCreate('reporter', 'web');
    $role->givePermissionTo('reports.view');
    $user = User::factory()->create();
    $user->assignRole('reporter');
    config(['taalim.admin_panel_roles' => ['admin', 'staff', 'reporter']]);
    $this->actingAs($user);

    $page = Livewire::test(Reports::class)->assertOk()->assertDontSee('6 500 DA');
    expect($page->instance()->paymentsByMethod())->toBe([]);
});

it('keeps reports from teachers', function () {
    $this->actingAs(userWithRole(User::ROLE_TEACHER))->get(Reports::getUrl())->assertForbidden();
});

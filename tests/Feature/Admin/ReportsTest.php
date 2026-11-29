<?php

use App\Enums\CourseStatus;
use App\Filament\Pages\Reports;
use App\Filament\Widgets\KpiOverview;
use App\Filament\Widgets\NeedsAttention;
use App\Filament\Widgets\RevenueChart;
use App\Models\SubscriptionRequest;
use App\Models\User;
use App\Services\Messaging\Messaging;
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

it('lists what the office has to do, each linked to its worklist', function () {
    $student = userWithRole('student');
    SubscriptionRequest::query()->create(['user_id' => $student->id, 'plan_id' => plan()->id]);
    $support = app(Messaging::class)->supportFor($student);
    app(Messaging::class)->send($student, $support, (string) Str::uuid(), 'Bonjour, une question');
    makeCourse(userWithRole('teacher'))->forceFill(['status' => CourseStatus::Review])->save();

    $this->actingAs(userWithRole(User::ROLE_ADMIN));
    $stats = collect((fn () => $this->getStats())->call(Livewire::test(NeedsAttention::class)->instance()))
        ->mapWithKeys(fn ($s) => [(string) $s->getLabel() => [$s->getValue(), $s->getUrl()]]);

    expect($stats[__('Payment requests')][0])->toBe(1)
        ->and($stats[__('Courses to review')][0])->toBe(1)
        ->and($stats[__('Courses to review')][1])->toContain('filters')
        ->and($stats[__('Unanswered support')][0])->toBe(1)
        ->and($stats[__('Classes without a link')][0])->toBe(0);

    // Staff don't review courses: no tile for it.
    $this->actingAs(userWithRole(User::ROLE_STAFF));
    $labels = collect((fn () => $this->getStats())->call(Livewire::test(NeedsAttention::class)->instance()))->map(fn ($s) => (string) $s->getLabel());
    expect($labels)->not->toContain(__('Courses to review'))->and($labels)->toContain(__('Unanswered support'));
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

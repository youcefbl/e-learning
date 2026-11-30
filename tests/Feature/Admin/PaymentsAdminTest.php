<?php

use App\Exceptions\ApiError;
use App\Filament\Resources\ClassGroups\ClassGroupResource;
use App\Filament\Resources\ClassGroups\Pages\EditClassGroup;
use App\Filament\Resources\ClassGroups\RelationManagers\EnrollmentsRelationManager;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\Plans\PlanResource;
use App\Filament\Resources\SubscriptionRequests\Pages\ListSubscriptionRequests;
use App\Filament\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Filament\Resources\Subscriptions\Pages\ViewSubscription;
use App\Filament\Resources\Subscriptions\RelationManagers\PaymentsRelationManager;
use App\Filament\Resources\Subscriptions\SubscriptionResource;
use App\Models\ClassGroup;
use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionRequest;
use App\Models\User;
use App\Services\Subscriptions\Subscriptions;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(fn () => Notification::fake());

it('opens the payment screens for staff, not the plans', function () {
    $this->actingAs(userWithRole(User::ROLE_STAFF));

    $this->get(SubscriptionResource::getUrl())->assertOk();
    $this->get(PaymentResource::getUrl())->assertOk();
    $this->get(PlanResource::getUrl())->assertForbidden();
});

it('records a payment from the subscriptions list', function () {
    $staff = userWithRole(User::ROLE_STAFF);
    $sub = app(Subscriptions::class)->create(userWithRole('student'), plan(['price' => 6500, 'duration_months' => 3]));
    $this->actingAs($staff);

    Livewire::test(ListSubscriptions::class)
        ->callTableAction('recordPayment', $sub, ['periods' => 1, 'amount' => 6500, 'method' => 'cash', 'reference' => 'R-12'])
        ->assertHasNoTableActionErrors();

    $payment = Payment::query()->firstOrFail();
    expect($payment->recorded_by)->toBe($staff->id)->and($payment->reference)->toBe('R-12')->and($sub->fresh()->status)->toBe('active');
});

it('refunds from the subscription page', function () {
    $sub = app(Subscriptions::class)->create(userWithRole('student'), plan());
    $payment = app(Subscriptions::class)->recordPayment($sub, ['amount' => 2500, 'method' => 'cash']);
    $this->actingAs(userWithRole(User::ROLE_ADMIN));

    Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $sub, 'pageClass' => ViewSubscription::class])
        ->callTableAction('refund', $payment, ['reason' => 'Doublon']);

    expect($payment->fresh()->refunded_at)->not->toBeNull()->and($sub->fresh()->status)->toBe('expired');
});

it('turns a request into a paid subscription', function () {
    $student = userWithRole('student');
    $request = SubscriptionRequest::query()->create(['user_id' => $student->id, 'plan_id' => plan()->id]);
    $this->actingAs(userWithRole(User::ROLE_STAFF));

    Livewire::test(ListSubscriptionRequests::class)
        ->callTableAction('recordPayment', $request, ['periods' => 2, 'amount' => 5000, 'method' => 'transfer']);

    expect($student->currentSubscription())->not->toBeNull()
        ->and($request->fresh()->status)->toBe('handled');
});

it('creates no subscription until the payment is confirmed', function () {
    $student = userWithRole('student');
    $request = SubscriptionRequest::query()->create(['user_id' => $student->id, 'plan_id' => plan()->id]);
    $this->actingAs(userWithRole(User::ROLE_STAFF));

    // Opening the form (mounting the action) saves nothing.
    Livewire::test(ListSubscriptionRequests::class)->mountTableAction('recordPayment', $request);
    expect(Subscription::query()->where('user_id', $student->id)->exists())->toBeFalse();

    Livewire::test(ListSubscriptionRequests::class)
        ->callTableAction('recordPayment', $request, ['periods' => 1, 'amount' => 2500, 'method' => 'cash']);

    expect(Payment::query()->where('user_id', $student->id)->count())->toBe(1)
        ->and(Subscription::query()->where('user_id', $student->id)->count())->toBe(1);
});

it('refuses a payment form opened before the student switched plans', function () {
    $student = userWithRole('student');
    $monthly = plan(['price' => 2500, 'duration_months' => 1]);
    $yearly = plan(['price' => 22000, 'duration_months' => 12]);
    $request = SubscriptionRequest::query()->create(['user_id' => $student->id, 'plan_id' => $monthly->id]);
    $this->actingAs(userWithRole(User::ROLE_STAFF));

    $page = Livewire::test(ListSubscriptionRequests::class)->mountTableAction('recordPayment', $request);
    // Meanwhile the student switches to the yearly plan from the app.
    $this->actingAs($student, 'sanctum')->postJson('/api/v1/subscription-requests', ['plan_id' => $yearly->id])->assertOk();
    $this->actingAs(User::query()->role(User::ROLE_STAFF)->first());
    $page->setTableActionData(['periods' => 1, 'amount' => 2500, 'method' => 'cash'])->callMountedTableAction();

    expect(Payment::query()->where('user_id', $student->id)->exists())->toBeFalse()
        ->and(Subscription::query()->where('user_id', $student->id)->exists())->toBeFalse()
        ->and($request->fresh()->status)->toBe('open');
});

it('refuses a direct payment when the subscription plan is not the one quoted', function () {
    $sub = app(Subscriptions::class)->create(userWithRole('student'), plan(['price' => 2500]));

    expect(fn () => app(Subscriptions::class)->recordPayment($sub, ['amount' => 2500, 'method' => 'cash', 'expected_plan_id' => plan()->id]))
        ->toThrow(ApiError::class);
    expect(Payment::query()->count())->toBe(0);
});

it('leaves a handled request alone when the student cancels or changes it afterwards', function () {
    $student = userWithRole('student');
    $request = SubscriptionRequest::query()->create(['user_id' => $student->id, 'plan_id' => plan()->id]);
    $this->actingAs(userWithRole(User::ROLE_STAFF));
    Livewire::test(ListSubscriptionRequests::class)->callTableAction('recordPayment', $request, ['periods' => 1, 'amount' => 2500, 'method' => 'cash']);

    $this->actingAs($student, 'sanctum')->deleteJson("/api/v1/subscription-requests/{$request->id}")->assertNoContent();
    expect($request->fresh()->status)->toBe('handled');
    $this->actingAs($student, 'sanctum')->postJson('/api/v1/subscription-requests', ['plan_id' => plan(['price' => 22000])->id])->assertCreated();
    expect($request->fresh()->plan_id)->toBe($request->plan_id);
});

it('records a payment dated a few days back from the request inbox', function () {
    $student = userWithRole('student');
    $request = SubscriptionRequest::query()->create(['user_id' => $student->id, 'plan_id' => plan()->id]);
    $this->actingAs(userWithRole(User::ROLE_STAFF));
    $paidOn = app(Subscriptions::class)->today()->subDays(3)->toDateString();

    Livewire::test(ListSubscriptionRequests::class)
        ->callTableAction('recordPayment', $request, ['periods' => 1, 'amount' => 2500, 'method' => 'cash', 'paid_on' => $paidOn])
        ->assertHasNoTableActionErrors();

    $payment = Payment::query()->where('user_id', $student->id)->sole();
    expect($payment->paid_on->toDateString())->toBe($paidOn)->and($payment->period_start->toDateString())->toBe($paidOn);
    $this->get('/receipts/'.$payment->receipt_code)->assertOk();
});

it('adds students to a group and warns when it is full', function () {
    $course = publish(makeCourse(userWithRole('teacher')));
    $group = ClassGroup::query()->create(['course_id' => $course->id, 'name' => 'A', 'capacity' => 1]);
    $students = [userWithRole('student'), userWithRole('student')];
    $this->actingAs(userWithRole(User::ROLE_STAFF));

    Livewire::test(EnrollmentsRelationManager::class, ['ownerRecord' => $group, 'pageClass' => EditClassGroup::class])
        ->callTableAction('add', data: ['users' => collect($students)->pluck('id')->all(), 'source' => 'staff'])
        ->assertHasTableActionErrors(['grant_reason']);
    Livewire::test(EnrollmentsRelationManager::class, ['ownerRecord' => $group, 'pageClass' => EditClassGroup::class])
        ->callTableAction('add', data: ['users' => collect($students)->pluck('id')->all(), 'source' => 'staff', 'grant_reason' => 'Bourse'])
        ->assertNotified();

    expect(Enrollment::query()->where('class_group_id', $group->id)->count())->toBe(2)
        ->and(Enrollment::query()->first()->source)->toBe('staff')
        ->and(Enrollment::query()->first()->grant_reason)->toBe('Bourse');
    $this->get(ClassGroupResource::getUrl())->assertOk();
});

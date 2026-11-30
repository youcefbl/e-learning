<?php

use App\Exceptions\ApiError;
use App\Models\Payment;
use App\Models\SubscriptionRequest;
use App\Notifications\SubscriptionActivated;
use App\Notifications\SubscriptionExpiring;
use App\Services\Subscriptions\Subscriptions;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->travelTo(now('Africa/Algiers')->setDate(2026, 3, 10)->setTime(10, 0));
    $this->service = app(Subscriptions::class);
});

it('starts a paid period today and notifies the student', function () {
    $student = userWithRole('student');
    $sub = $this->service->create($student, plan(['duration_months' => 1]));

    $payment = $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash']);

    expect($payment->period_start->toDateString())->toBe('2026-03-10')
        ->and($payment->period_end->toDateString())->toBe('2026-04-09')
        ->and($sub->fresh()->status)->toBe('active');
    Notification::assertSentTo($student, SubscriptionActivated::class);
});

it('stacks early renewals after the current period (no lost days)', function () {
    $sub = $this->service->create(userWithRole('student'), plan(['duration_months' => 3]));
    $this->service->recordPayment($sub, ['amount' => 6500, 'method' => 'cash']);
    $second = $this->service->recordPayment($sub, ['amount' => 6500, 'method' => 'transfer']);

    expect($second->period_start->toDateString())->toBe('2026-06-10')
        ->and($sub->fresh()->paid_until->toDateString())->toBe('2026-09-09');
});

it('starts again from today after a lapse', function () {
    $sub = $this->service->create(userWithRole('student'), plan());
    $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash']);
    $this->travel(60)->days();

    $p = $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash']);
    expect($p->period_start->toDateString())->toBe('2026-05-09');
});

it('records several periods at once', function () {
    $sub = $this->service->create(userWithRole('student'), plan());
    $p = $this->service->recordPayment($sub, ['amount' => 7500, 'method' => 'cash', 'periods' => 3]);

    expect($p->period_end->toDateString())->toBe('2026-06-09');
});

it('ignores a double submit with the same idempotency key', function () {
    $sub = $this->service->create(userWithRole('student'), plan());
    $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash', 'idempotency_key' => 'k1']);
    $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash', 'idempotency_key' => 'k1']);

    expect(Payment::query()->count())->toBe(1);
});

it('refunds a payment and moves later periods back', function () {
    $sub = $this->service->create(userWithRole('student'), plan());
    $first = $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash']);
    $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash']);

    $this->service->refund($first, 'Erreur de saisie');

    expect($sub->fresh()->paid_until->toDateString())->toBe('2026-04-09');
});

it('moves only periods stacked right after a refunded one', function () {
    $sub = $this->service->create(userWithRole('student'), plan());
    $first = $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash']);   // 10 Mar – 9 Apr
    $second = $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash']);  // 10 Apr – 9 May
    $third = $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash']);   // 10 May – 9 Jun

    $this->service->refund($second, 'Erreur de saisie');

    expect($first->fresh()->period_end->toDateString())->toBe('2026-04-09')
        ->and($third->fresh()->period_start->toDateString())->toBe('2026-04-10')
        ->and($third->fresh()->period_end->toDateString())->toBe('2026-05-09')
        ->and($sub->fresh()->paid_until->toDateString())->toBe('2026-05-09');
});

it('keeps a period bought after a lapse when an older payment is refunded', function () {
    $this->travelTo(now('Africa/Algiers')->setDate(2026, 1, 10)->setTime(10, 0));
    $sub = $this->service->create(userWithRole('student'), plan());
    $january = $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash']); // 10 Jan – 9 Feb
    $this->travelTo(now('Africa/Algiers')->setDate(2026, 4, 10)->setTime(10, 0));
    $this->service->expireLapsed();
    $april = $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash']);   // 10 Apr – 9 May

    $this->service->refund($january, 'Erreur de saisie');

    expect($april->fresh()->period_start->toDateString())->toBe('2026-04-10')
        ->and($april->fresh()->period_end->toDateString())->toBe('2026-05-09')
        ->and($sub->fresh()->status)->toBe('active')
        ->and($sub->fresh()->paid_until->toDateString())->toBe('2026-05-09');
});

it('keeps month ends right when a stacked period moves back', function () {
    $this->travelTo(now('Africa/Algiers')->setDate(2028, 1, 31)->setTime(10, 0));
    $sub = $this->service->create(userWithRole('student'), plan());
    $first = $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash']);  // 31 Jan – 28 Feb (leap year: 29 Feb exists)
    $second = $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash']); // 29 Feb – 28 Mar

    expect($first->period_end->toDateString())->toBe('2028-02-28');

    $this->service->refund($first, 'Erreur');

    expect($second->fresh()->period_start->toDateString())->toBe('2028-01-31')
        ->and($second->fresh()->period_end->toDateString())->toBe('2028-02-28');
});

it('refuses to refund the same payment twice', function () {
    $sub = $this->service->create(userWithRole('student'), plan());
    $payment = $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash']);
    $this->service->refund($payment, 'Erreur');

    expect(fn () => $this->service->refund($payment, 'Erreur'))->toThrow(ApiError::class);
});

it('never returns another subscription\'s payment for a reused key', function () {
    $a = $this->service->create(userWithRole('student'), plan());
    $b = $this->service->create(userWithRole('student'), plan());
    $this->service->recordPayment($a, ['amount' => 2500, 'method' => 'cash', 'idempotency_key' => 'same']);

    expect(fn () => $this->service->recordPayment($b, ['amount' => 2500, 'method' => 'cash', 'idempotency_key' => 'same']))
        ->toThrow(ApiError::class);
    expect($b->fresh()->status)->toBe('pending');
});

it('keeps access until the paid date after cancelling', function () {
    $student = userWithRole('student');
    $sub = $this->service->create($student, plan());
    $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash']);
    $this->service->cancel($sub->fresh());

    expect($sub->fresh()->status)->toBe('cancelled')->and($student->currentSubscription()?->id)->toBe($sub->id);

    $this->travelTo(now()->setDate(2026, 4, 10));
    $this->artisan('taalim:subscriptions-daily')->assertSuccessful();
    expect($sub->fresh()->status)->toBe('expired')->and($student->currentSubscription())->toBeNull();
});

it('sends reminders 7 days and 1 day before the end, once', function () {
    $student = userWithRole('student');
    $sub = $this->service->create($student, plan());
    $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash']); // until 2026-04-09

    $this->travelTo(now()->setDate(2026, 4, 2)->setTime(8, 0));
    $this->artisan('taalim:subscriptions-daily');
    $this->artisan('taalim:subscriptions-daily');
    Notification::assertSentToTimes($student, SubscriptionExpiring::class, 1);

    $this->travelTo(now()->setDate(2026, 4, 8)->setTime(8, 0));
    $this->artisan('taalim:subscriptions-daily');
    Notification::assertSentToTimes($student, SubscriptionExpiring::class, 2);
});

it('lists plans and lets a student request one', function () {
    $plan = plan();
    $student = userWithRole('student');

    $this->getJson('/api/v1/plans')->assertOk()->assertJsonPath('data.0.price', 2500)->assertJsonPath('currency', 'DZD');

    $this->actingAs($student, 'sanctum')->postJson('/api/v1/subscription-requests', ['plan_id' => $plan->id])
        ->assertCreated()->assertJsonPath('next_step.type', 'instructions');
    // A second request replaces the first (one open request at a time).
    $this->actingAs($student, 'sanctum')->postJson('/api/v1/subscription-requests', ['plan_id' => $plan->id])->assertOk();
    expect(SubscriptionRequest::query()->where('status', 'open')->count())->toBe(1);

    $this->actingAs($student, 'sanctum')->getJson('/api/v1/my/subscription')->assertJsonPath('open_request.plan.id', $plan->id)->assertJsonPath('subscription', null);
});

it('closes open requests when a payment is recorded', function () {
    $student = userWithRole('student');
    $plan = plan();
    SubscriptionRequest::query()->create(['user_id' => $student->id, 'plan_id' => $plan->id]);
    $this->service->recordPayment($this->service->create($student, $plan), ['amount' => 2500, 'method' => 'cash']);

    expect(SubscriptionRequest::query()->first()->status)->toBe('handled');
    $this->actingAs($student, 'sanctum')->getJson('/api/v1/my/subscription')
        ->assertJsonPath('subscription.is_current', true)->assertJsonPath('subscription.paid_until', '2026-04-09')->assertJsonCount(1, 'payments');
});

it('starts the period on the day the student paid when the office records it later', function () {
    // Monthly subscription that ended on 1 March; the student paid on 3 March, recorded on 10 March.
    $sub = $this->service->create(userWithRole('student'), plan());
    $sub->forceFill(['status' => 'expired', 'paid_until' => '2026-03-01'])->save();

    $payment = $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash', 'paid_on' => '2026-03-03']);

    expect($payment->paid_on->toDateString())->toBe('2026-03-03')
        ->and($payment->period_start->toDateString())->toBe('2026-03-03')
        ->and($payment->period_end->toDateString())->toBe('2026-04-02')
        ->and($payment->receiptNumber())->toContain('2026');
});

it('still stacks after the current period when the student paid while access was running', function () {
    $sub = $this->service->create(userWithRole('student'), plan());
    $sub->forceFill(['status' => 'active', 'paid_until' => '2026-03-20'])->save();

    $payment = $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash', 'paid_on' => '2026-03-05']);

    expect($payment->period_start->toDateString())->toBe('2026-03-21');
});

it('refuses a payment date in the future or too far back', function () {
    $sub = $this->service->create(userWithRole('student'), plan());

    expect(fn () => $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash', 'paid_on' => '2026-03-11']))->toThrow(ApiError::class)
        ->and(fn () => $this->service->recordPayment($sub, ['amount' => 2500, 'method' => 'cash', 'paid_on' => '2025-12-01']))->toThrow(ApiError::class);
    expect(Payment::query()->count())->toBe(0);
});

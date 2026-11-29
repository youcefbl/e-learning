<?php

use App\Filament\Pages\Reports;
use App\Filament\Resources\Subscriptions\Pages\ViewSubscription;
use App\Filament\Resources\Subscriptions\RelationManagers\PaymentsRelationManager;
use App\Models\User;
use App\Services\Subscriptions\Subscriptions;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/*
| Security plan S4, front-desk cash: refunds need their own permission, every refund is shown
| to the other admins, receipts can be checked by anyone, and the daily cash report.
*/

beforeEach(fn () => Notification::fake());

function paidSubscription(User $staff, int $amount = 2500, string $method = 'cash'): array
{
    $sub = app(Subscriptions::class)->create(userWithRole('student', ['name' => 'Yacine Benali']), plan());
    $payment = app(Subscriptions::class)->recordPayment($sub, ['amount' => $amount, 'method' => $method], $staff);

    return [$sub, $payment];
}

it('does not let office staff refund the payments they take', function () {
    $staff = userWithRole(User::ROLE_STAFF);
    [$sub, $payment] = paidSubscription($staff);
    $this->actingAs($staff);

    Livewire::test(PaymentsRelationManager::class, ['ownerRecord' => $sub, 'pageClass' => ViewSubscription::class])
        ->assertTableActionHidden('refund', $payment);
});

it('records who refunded and tells the other admins', function () {
    $staff = userWithRole(User::ROLE_STAFF);
    $admin = userWithRole(User::ROLE_ADMIN);
    $other = userWithRole(User::ROLE_ADMIN);
    [, $payment] = paidSubscription($staff);

    app(Subscriptions::class)->refund($payment, 'Erreur de saisie', $admin);

    expect($payment->fresh()->refunded_by)->toBe($admin->id);
    Notification::assertSentTo($other, DatabaseNotification::class);
    Notification::assertNotSentTo($admin, DatabaseNotification::class);
});

it('gives each payment a receipt anyone can check, with the full name only for the student and staff', function () {
    $staff = userWithRole(User::ROLE_STAFF);
    [$sub, $payment] = paidSubscription($staff, 6500);

    expect($payment->receipt_code)->toMatch('/^[a-z0-9]{12}$/');
    $this->get($payment->receiptUrl())->assertOk()
        ->assertSee($payment->receiptNumber())->assertSee('6 500')->assertSee('Y. B.')->assertDontSee('Yacine Benali')
        ->assertSee('<svg', false);

    $this->actingAs($sub->user, 'web')->get($payment->receiptUrl())->assertSee('Yacine Benali');
    $this->actingAs($staff, 'web')->get($payment->receiptUrl())->assertSee('Yacine Benali');

    app(Subscriptions::class)->refund($payment, 'Annulé', userWithRole(User::ROLE_ADMIN));
    // The public site is in Arabic by default.
    $this->get($payment->receiptUrl())->assertSee(e(__('This receipt is real, but the payment was refunded on :date. It no longer gives access.', ['date' => now()->locale('ar')->isoFormat('LL')], 'ar')), false);

    $this->get('/receipts/aaaaaaaaaaaa')->assertNotFound();
});

it('shows the receipt link in the app', function () {
    [$sub, $payment] = paidSubscription(userWithRole(User::ROLE_STAFF));

    $this->actingAs($sub->user, 'sanctum')->getJson('/api/v1/my/subscription')->assertOk()
        ->assertJsonPath('payments.0.receipt_url', $payment->receiptUrl())
        ->assertJsonPath('payments.0.receipt_number', $payment->receiptNumber());
});

it('reports cash to hand in by staff member', function () {
    $amina = userWithRole(User::ROLE_STAFF, ['name' => 'Amina']);
    $karim = userWithRole(User::ROLE_STAFF, ['name' => 'Karim']);
    paidSubscription($amina, 2500);
    paidSubscription($amina, 6500, 'transfer');
    [, $refunded] = paidSubscription($karim, 2500);
    $admin = userWithRole(User::ROLE_ADMIN, ['name' => 'Admin']);
    app(Subscriptions::class)->refund($refunded, 'Double', $admin);
    $this->actingAs($admin);

    $rows = collect(Livewire::test(Reports::class)->instance()->cashByStaff())->keyBy('label');

    expect($rows['Amina'])->toMatchArray(['payments' => 2, 'cash' => 2500, 'other' => 6500, 'hand_in' => 2500])
        ->and($rows['Karim'])->toMatchArray(['payments' => 1, 'cash' => 2500, 'hand_in' => 2500])
        ->and($rows['Admin'])->toMatchArray(['refunds' => 1, 'refunded' => 2500, 'hand_in' => -2500]);
    $this->get(Reports::getUrl())->assertOk()->assertSee(__('Cash by staff member'));
});

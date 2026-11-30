<?php

namespace App\Services\Subscriptions;

use App\Exceptions\ApiError;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionRequest;
use App\Models\User;
use App\Notifications\SubscriptionActivated;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Subscription periods and manual payments.
 *
 * A payment covers one plan period. It starts the day after the current paid_until
 * (or today if the subscription has lapsed) and lasts duration_months, so paying
 * early never loses days. Refunding a payment removes its period (see refund()).
 */
class Subscriptions
{
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::today(config('taalim.default_timezone'));
    }

    public function create(User $student, Plan $plan, ?User $by = null): Subscription
    {
        return Subscription::query()->create([
            'user_id' => $student->id,
            'plan_id' => $plan->id,
            'status' => Subscription::PENDING,
            'created_by' => $by?->id,
        ]);
    }

    /**
     * @param  array{amount: int, method: string, reference?: ?string, receipt_media_id?: ?int, periods?: int, idempotency_key?: ?string}  $data
     */
    public function recordPayment(Subscription $subscription, array $data, ?User $by = null, string $gateway = 'manual'): Payment
    {
        $key = ($data['idempotency_key'] ?? null) ?: null;

        try {
            return $this->recordPaymentOnce($subscription, $data, $by, $gateway, $key);
        } catch (UniqueConstraintViolationException $e) {
            // The same submission arrived twice at once: the other request saved it.
            return $this->existingPayment($subscription, $key) ?? throw $e;
        }
    }

    /** @param  array{amount: int, method: string, reference?: ?string, receipt_media_id?: ?int, periods?: int, expected_plan_id?: int, paid_on?: ?string}  $data */
    protected function recordPaymentOnce(Subscription $subscription, array $data, ?User $by, string $gateway, ?string $key): Payment
    {
        return DB::transaction(function () use ($subscription, $data, $by, $gateway, $key) {
            // Lock order, for every path that records a payment: the student's open requests, then
            // the subscription (the request inbox locks its request first too). No deadlock between them.
            SubscriptionRequest::query()->where('user_id', $subscription->user_id)->where('status', 'open')->orderBy('id')->lockForUpdate()->get();
            $subscription = Subscription::query()->whereKey($subscription->id)->lockForUpdate()->with('plan')->firstOrFail();

            // A form opened for another plan must not pay for this one at its old price.
            if (isset($data['expected_plan_id']) && $subscription->plan_id !== (int) $data['expected_plan_id']) {
                throw new ApiError('plan_changed', __('The student changed the plan since you opened this form. Close it and open it again.'), 409);
            }

            // Retried submission (double click, network retry): return what was saved the first time.
            if ($key && ($existing = $this->existingPayment($subscription, $key))) {
                return $existing;
            }

            $paidOn = $this->paidOn($data['paid_on'] ?? null);
            ['start' => $start, 'end' => $end] = $this->periodFor($subscription, (int) ($data['periods'] ?? 1), $paidOn);

            $payment = Payment::query()->create([
                'subscription_id' => $subscription->id,
                'user_id' => $subscription->user_id,
                'amount' => $data['amount'],
                'paid_on' => $paidOn->toDateString(),
                'method' => $data['method'],
                'gateway' => $gateway,
                'reference' => $data['reference'] ?? null,
                'receipt_media_id' => $data['receipt_media_id'] ?? null,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'recorded_by' => $by?->id,
                'idempotency_key' => $key,
                'receipt_code' => Payment::newReceiptCode(),
            ]);

            $wasActive = $subscription->isCurrent();
            $subscription->forceFill(['status' => Subscription::ACTIVE, 'paid_until' => $end->toDateString(), 'cancelled_at' => null])->save();

            // Open requests for this student are now handled.
            SubscriptionRequest::query()->where('user_id', $subscription->user_id)->where('status', 'open')
                ->update(['status' => 'handled', 'handled_by' => $by?->id, 'handled_at' => now()]);

            DB::afterCommit(fn () => $subscription->user->notify(new SubscriptionActivated($subscription->fresh('plan'), renewed: $wasActive)));

            return $payment;
        });
    }

    /** How many days back a payment can be dated (cash handed in before it was recorded). */
    public const MAX_BACKDATE_DAYS = 60;

    /**
     * The period a payment buys. It starts the day after the current paid period, or on the day
     * the student paid if their access had already ended by then, so recording a payment late
     * never costs the student days.
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable}
     */
    public function periodFor(Subscription $subscription, int $periods, ?CarbonImmutable $paidOn = null): array
    {
        $paidOn ??= $this->today();
        $paidUntil = $subscription->paid_until ? CarbonImmutable::parse($subscription->paid_until->toDateString()) : null;
        $start = $paidUntil && $paidUntil->gte($paidOn) ? $paidUntil->addDay() : $paidOn;

        return ['start' => $start, 'end' => $start->addMonthsNoOverflow($subscription->plan->duration_months * max(1, $periods))->subDay()];
    }

    /** The payment's business date: today by default, never in the future, at most 60 days back. */
    protected function paidOn(mixed $value): CarbonImmutable
    {
        $today = $this->today();
        if ($value === null || $value === '') {
            return $today;
        }
        $day = CarbonImmutable::parse($value, config('taalim.default_timezone'))->startOfDay();
        if ($day->gt($today) || $day->lt($today->subDays(self::MAX_BACKDATE_DAYS))) {
            throw new ApiError('invalid_payment_date', __('The payment date must be today or within the last :days days.', ['days' => self::MAX_BACKDATE_DAYS]), 422);
        }

        return $day;
    }

    /** A key only ever matches a payment of the same subscription. */
    protected function existingPayment(Subscription $subscription, ?string $key): ?Payment
    {
        if (! $key) {
            return null;
        }
        $payment = Payment::query()->where('idempotency_key', $key)->first();
        if ($payment && $payment->subscription_id !== $subscription->id) {
            throw new ApiError('idempotency_key_reused', __('This payment key was already used for another subscription.'), 409);
        }

        return $payment;
    }

    /**
     * Refunds a payment and takes its period away.
     *
     * Periods paid in advance were stacked right after it (each starting the day after the
     * previous one ended): that unbroken chain moves back to the refunded period's start, each
     * keeping its length. Periods after a gap were bought separately after a lapse and keep
     * their dates.
     */
    public function refund(Payment $payment, string $reason, ?User $by = null): void
    {
        DB::transaction(function () use ($payment, $reason, $by) {
            $subscription = Subscription::query()->whereKey($payment->subscription_id)->lockForUpdate()->firstOrFail();
            $payment = Payment::query()->whereKey($payment->id)->firstOrFail();
            if ($payment->refunded_at) {
                throw new ApiError('already_refunded', __('This payment was already refunded.'), 409);
            }

            $payment->forceFill(['refunded_at' => now(), 'refund_reason' => $reason, 'refunded_by' => $by?->id])->save();
            activity()->causedBy($by)->performedOn($payment)->withProperties(['reason' => $reason])->log('payment.refunded');
            // Every refund is seen by the other admins (security plan S4: cash at the front desk).
            DB::afterCommit(fn () => $this->notifyRefund($payment->fresh(['user', 'recorder']), $by));

            $cursor = CarbonImmutable::parse($payment->period_start->toDateString());
            $chainEnd = CarbonImmutable::parse($payment->period_end->toDateString());
            foreach (Payment::query()->where('subscription_id', $subscription->id)->whereNull('refunded_at')
                ->where('period_start', '>', $payment->period_end)->orderBy('period_start')->get() as $later) {
                if (! $later->period_start->isSameDay($chainEnd->addDay())) {
                    break; // a gap: this period and the ones after it stay where they are
                }
                $chainEnd = CarbonImmutable::parse($later->period_end->toDateString());
                $months = max(1, (int) round($later->period_start->diffInMonths($later->period_end->copy()->addDay())));
                $end = $cursor->addMonthsNoOverflow($months)->subDay();
                $later->forceFill(['period_start' => $cursor->toDateString(), 'period_end' => $end->toDateString()])->save();
                $cursor = $end->addDay();
            }
            $lastEnd = Payment::query()->where('subscription_id', $subscription->id)->whereNull('refunded_at')->max('period_end');

            $subscription->forceFill([
                'paid_until' => $lastEnd,
                'status' => $lastEnd && CarbonImmutable::parse($lastEnd)->gte($this->today()) ? $subscription->status : Subscription::EXPIRED,
            ])->save();
        });
    }

    protected function notifyRefund(Payment $payment, ?User $by): void
    {
        $admins = User::query()->role(User::ROLE_ADMIN)->where('is_active', true)->when($by, fn ($query) => $query->whereKeyNot($by->id))->get();
        if ($admins->isEmpty()) {
            return;
        }

        $samePerson = $by && $payment->recorded_by === $by->id;
        FilamentNotification::make()
            ->title(__('Payment refunded'))
            ->body(__(':by refunded :amount paid by :student (receipt :receipt). Reason: :reason', [
                'by' => $by?->name ?? __('System'),
                'amount' => number_format($payment->amount, 0, ',', ' ').' DA',
                'student' => $payment->user?->name,
                'receipt' => $payment->receiptNumber(),
                'reason' => $payment->refund_reason,
            ]).($samePerson ? ' '.__('The same person recorded this payment.') : ''))
            ->icon('heroicon-o-arrow-uturn-left')
            ->color($samePerson ? 'danger' : 'warning')
            ->sendToDatabase($admins);
    }

    /** Stop renewing. Access continues until paid_until. */
    public function cancel(Subscription $subscription): void
    {
        $subscription->forceFill([
            'status' => $subscription->isCurrent() ? Subscription::CANCELLED : Subscription::EXPIRED,
            'cancelled_at' => now(),
        ])->save();
    }

    /** Daily: mark lapsed subscriptions expired. Returns how many changed. */
    public function expireLapsed(): int
    {
        return Subscription::query()
            ->whereIn('status', [Subscription::ACTIVE, Subscription::CANCELLED])
            ->whereDate('paid_until', '<', $this->today()->toDateString())
            ->update(['status' => Subscription::EXPIRED, 'updated_at' => now()]);
    }
}

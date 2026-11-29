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
use Illuminate\Support\Facades\DB;

/**
 * Subscription periods and manual payments.
 *
 * A payment covers one plan period. It starts the day after the current paid_until
 * (or today if the subscription has lapsed) and lasts duration_months, so paying
 * early never loses days. Refunding a payment recomputes paid_until from the
 * remaining payments.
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
        if (! empty($data['idempotency_key'])) {
            $existing = Payment::query()->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($subscription, $data, $by, $gateway) {
            $subscription = Subscription::query()->whereKey($subscription->id)->lockForUpdate()->with('plan')->firstOrFail();
            $periods = max(1, (int) ($data['periods'] ?? 1));

            $today = $this->today();
            $paidUntil = $subscription->paid_until ? CarbonImmutable::parse($subscription->paid_until->toDateString()) : null;
            $start = $paidUntil && $paidUntil->gte($today) ? $paidUntil->addDay() : $today;
            $end = $start->addMonthsNoOverflow($subscription->plan->duration_months * $periods)->subDay();

            $payment = Payment::query()->create([
                'subscription_id' => $subscription->id,
                'user_id' => $subscription->user_id,
                'amount' => $data['amount'],
                'method' => $data['method'],
                'gateway' => $gateway,
                'reference' => $data['reference'] ?? null,
                'receipt_media_id' => $data['receipt_media_id'] ?? null,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'recorded_by' => $by?->id,
                'idempotency_key' => $data['idempotency_key'] ?? null,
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

    public function refund(Payment $payment, string $reason, ?User $by = null): void
    {
        if ($payment->refunded_at) {
            throw new ApiError('already_refunded', __('This payment was already refunded.'), 409);
        }

        DB::transaction(function () use ($payment, $reason, $by) {
            $payment->forceFill(['refunded_at' => now(), 'refund_reason' => $reason])->save();
            activity()->causedBy($by)->performedOn($payment)->withProperties(['reason' => $reason])->log('payment.refunded');

            $subscription = $payment->subscription()->lockForUpdate()->first();

            // Later payments were stacked after the refunded one: lay them out again from its start,
            // keeping each one's length in months.
            $cursor = CarbonImmutable::parse($payment->period_start->toDateString());
            Payment::query()->where('subscription_id', $subscription->id)->whereNull('refunded_at')
                ->where('period_start', '>', $payment->period_end)
                ->orderBy('period_start')
                ->get()
                ->each(function (Payment $p) use (&$cursor) {
                    $months = max(1, (int) round($p->period_start->diffInMonths($p->period_end->copy()->addDay())));
                    $end = $cursor->addMonthsNoOverflow($months)->subDay();
                    $p->forceFill(['period_start' => $cursor->toDateString(), 'period_end' => $end->toDateString()])->save();
                    $cursor = $end->addDay();
                });
            $lastEnd = Payment::query()->where('subscription_id', $subscription->id)->whereNull('refunded_at')->max('period_end');

            $subscription->forceFill([
                'paid_until' => $lastEnd,
                'status' => $lastEnd && CarbonImmutable::parse($lastEnd)->gte($this->today()) ? $subscription->status : Subscription::EXPIRED,
            ])->save();
        });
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

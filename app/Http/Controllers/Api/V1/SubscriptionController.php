<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiError;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionRequest;
use App\Services\Payments\PaymentGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Plans, the student's subscription and requests to subscribe.
 *
 * @tags Subscriptions
 */
class SubscriptionController extends Controller
{
    /**
     * Active plans with prices in DZD.
     *
     * @unauthenticated
     */
    public function plans(): JsonResponse
    {
        return response()->json([
            'data' => Plan::query()->where('is_active', true)->orderBy('sort')->orderBy('price')->with('courses:id,slug,title,language')->get()
                ->map(fn (Plan $p) => $this->planJson($p)),
            'currency' => 'DZD',
            // Written by the school in Settings → Subscriptions; null until then.
            'payment_instructions' => setting('subscriptions.payment_instructions'),
        ]);
    }

    public function show(Request $request, PaymentGateway $gateway): JsonResponse
    {
        $user = $request->user();
        $current = $user->currentSubscription();
        $latest = $current ?? $user->subscriptions()->with('plan')->latest()->first();
        $request_ = SubscriptionRequest::query()->where('user_id', $user->id)->where('status', 'open')->with('plan')->latest()->first();

        return response()->json([
            'subscription' => $latest ? [
                'id' => $latest->id,
                'plan' => $this->planJson($latest->plan),
                'status' => $latest->status,
                'is_current' => $latest->isCurrent(),
                'paid_until' => $latest->paid_until?->toDateString(),
                'days_left' => $latest->paid_until ? (int) today(config('taalim.default_timezone'))->diffInDays($latest->paid_until, false) : null,
            ] : null,
            'payments' => Payment::query()->where('user_id', $user->id)->latest('created_at')->limit(24)->get()->map(fn (Payment $p) => [
                'id' => $p->id,
                'amount' => $p->amount,
                'method' => $p->method,
                'period_start' => $p->period_start->toDateString(),
                'period_end' => $p->period_end->toDateString(),
                'paid_at' => $p->created_at->toIso8601String(),
                // The day the student paid (can be before the office recorded it).
                'paid_on' => ($p->paid_on ?? $p->created_at)->toDateString(),
                'refunded' => $p->refunded_at !== null,
                'receipt_number' => $p->receiptNumber(),
                // Printable receipt with a QR code anyone can check.
                'receipt_url' => $p->receiptUrl(),
            ]),
            'open_request' => $request_ ? ['id' => $request_->id, 'plan' => $this->planJson($request_->plan), 'created_at' => $request_->created_at->toIso8601String()] : null,
            'payment' => ['online' => $gateway->isOnline()],
        ]);
    }

    /** Ask to subscribe to a plan; the school office takes it from there. One open request at a time. */
    public function request(Request $request, PaymentGateway $gateway): JsonResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', 'integer'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);
        $plan = Plan::query()->where('is_active', true)->findOrFail($data['plan_id']);

        // Locked: if the office is recording a payment for this request right now, wait for it and
        // then leave the handled request alone (a new one is opened instead).
        $open = DB::transaction(function () use ($request, $plan, $data) {
            $open = SubscriptionRequest::query()->where('user_id', $request->user()->id)->where('status', 'open')->lockForUpdate()->first();
            if ($open) {
                $open->update(['plan_id' => $plan->id, 'message' => $data['message'] ?? $open->message]);

                return $open;
            }

            return SubscriptionRequest::query()->create(['user_id' => $request->user()->id, 'plan_id' => $plan->id, 'message' => $data['message'] ?? null]);
        });

        $pending = new Subscription(['plan_id' => $plan->id]);
        $pending->setRelation('plan', $plan);

        return response()->json([
            'id' => $open->id,
            'plan' => $this->planJson($plan),
            'next_step' => $gateway->initiate($pending, $plan->price),
        ], $open->wasRecentlyCreated ? 201 : 200);
    }

    public function cancelRequest(Request $request, SubscriptionRequest $subscriptionRequest): Response
    {
        if ($subscriptionRequest->user_id !== $request->user()->id) {
            throw new ApiError('not_found', __('Not found.'), 404);
        }
        // Only an open request can be cancelled; one the office already handled stays handled.
        SubscriptionRequest::query()->whereKey($subscriptionRequest->id)->where('status', 'open')->update(['status' => 'cancelled', 'updated_at' => now()]);

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    protected function planJson(Plan $p): array
    {
        return [
            'id' => $p->id,
            'name' => $p->translate('name'),
            'description' => $p->translate('description'),
            'price' => $p->price,
            'duration_months' => $p->duration_months,
            'monthly_price' => (int) round($p->price / max(1, $p->duration_months)),
            'scope' => $p->scope,
            'courses' => $p->scope === Plan::SCOPE_SELECTED && $p->relationLoaded('courses')
                ? $p->courses->map(fn ($c) => ['id' => $c->id, 'slug' => $c->slug, 'title' => $c->translate('title')])->values()
                : [],
        ];
    }
}

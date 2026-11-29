<?php

namespace App\Services\Payments;

use App\Models\Subscription;

/** Pay at the school office; staff record the payment in the back office. */
class ManualGateway implements PaymentGateway
{
    public function key(): string
    {
        return 'manual';
    }

    public function isOnline(): bool
    {
        return false;
    }

    public function initiate(Subscription $subscription, int $amount): array
    {
        return [
            'type' => 'instructions',
            'message' => __('Pay :amount DA at the school office (cash or bank transfer). Your access starts as soon as the payment is recorded.', [
                'amount' => number_format($amount, 0, ',', ' '),
            ]),
        ];
    }
}

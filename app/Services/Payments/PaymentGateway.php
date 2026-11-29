<?php

namespace App\Services\Payments;

use App\Models\Subscription;

/**
 * A way to collect money for a subscription. v1 has only ManualGateway (cash or
 * transfer at the school office, recorded by staff). An online gateway (Edahabia/CIB
 * through Chargily) can be added later: it would create a checkout in initiate(),
 * and its webhook would call Subscriptions::recordPayment() with gateway = its key().
 */
interface PaymentGateway
{
    public function key(): string;

    /** Whether students can pay by themselves in the app. */
    public function isOnline(): bool;

    /**
     * Start paying for a subscription period.
     *
     * @return array{type: 'instructions'|'redirect', message?: string, url?: string}
     */
    public function initiate(Subscription $subscription, int $amount): array;
}

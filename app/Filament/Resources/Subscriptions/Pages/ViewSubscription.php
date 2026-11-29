<?php

namespace App\Filament\Resources\Subscriptions\Pages;

use App\Filament\Resources\Subscriptions\PaymentForm;
use App\Filament\Resources\Subscriptions\SubscriptionResource;
use App\Models\Subscription;
use Filament\Resources\Pages\ViewRecord;

class ViewSubscription extends ViewRecord
{
    protected static string $resource = SubscriptionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            PaymentForm::action('recordPayment', fn (Subscription $r) => $r)->after(fn () => $this->refreshFormData(['status', 'paid_until'])),
            SubscriptionResource::cancelAction(),
        ];
    }
}

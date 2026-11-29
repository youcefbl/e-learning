<?php

namespace App\Filament\Resources\Subscriptions\Pages;

use App\Filament\Resources\Subscriptions\SubscriptionResource;
use Filament\Resources\Pages\CreateRecord;

/** Creates a pending subscription; the next screen records the first payment. */
class CreateSubscription extends CreateRecord
{
    protected static string $resource = SubscriptionResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + ['status' => 'pending', 'created_by' => auth()->id()];
    }

    protected function getRedirectUrl(): string
    {
        return SubscriptionResource::getUrl('view', ['record' => $this->record]);
    }
}

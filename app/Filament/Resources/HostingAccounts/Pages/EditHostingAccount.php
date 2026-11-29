<?php

namespace App\Filament\Resources\HostingAccounts\Pages;

use App\Filament\Resources\HostingAccounts\HostingAccountResource;
use App\Models\HostingAccount;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditHostingAccount extends EditRecord
{
    protected static string $resource = HostingAccountResource::class;

    /** Secrets are never sent back to the browser. */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $creds = $this->record->credentials ?? [];
        $data['credentials'] = ['account_id' => $creds['account_id'] ?? null, 'client_id' => $creds['client_id'] ?? null, 'client_email' => $creds['client_email'] ?? null];

        return $data;
    }

    /** Empty secret fields keep the saved values. */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['credentials'] = array_merge($this->record->credentials ?? [], array_filter($data['credentials'] ?? [], 'filled'));
        $data['status'] = 'unchecked';

        return $data;
    }

    protected function afterSave(): void
    {
        if ($this->record->is_default) {
            HostingAccount::query()->whereKeyNot($this->record->id)->update(['is_default' => false]);
        }
    }

    protected function getHeaderActions(): array
    {
        return [HostingAccountResource::testAction(), DeleteAction::make()];
    }
}

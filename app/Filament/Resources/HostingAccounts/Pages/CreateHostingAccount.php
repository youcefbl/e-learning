<?php

namespace App\Filament\Resources\HostingAccounts\Pages;

use App\Filament\Resources\HostingAccounts\HostingAccountResource;
use App\Models\HostingAccount;
use Filament\Resources\Pages\CreateRecord;

class CreateHostingAccount extends CreateRecord
{
    protected static string $resource = HostingAccountResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['credentials'] ??= [];

        return $data;
    }

    protected function afterCreate(): void
    {
        if ($this->record->is_default) {
            HostingAccount::query()->whereKeyNot($this->record->id)->update(['is_default' => false]);
        }
    }
}

<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\Users\UserResource;
use Filament\Resources\Pages\CreateRecord;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    /** Security events: an account created with roles by someone in the office. */
    protected function afterCreate(): void
    {
        activity('security')->causedBy(auth()->user())->performedOn($this->record)
            ->withProperties(['added' => $this->record->getRoleNames()->all(), 'removed' => []])
            ->event('roles_changed')->log('security.roles_changed');
    }
}

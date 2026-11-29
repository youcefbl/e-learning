<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\SecurityFlags\SecurityFlagResource;
use App\Filament\Resources\Users\UserResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Security plan S3: stop (or allow again) opening lessons, without disabling the account.
            Action::make('pauseContent')->label(fn () => $this->record->content_frozen_at ? __('Resume access to lessons') : __('Pause access to lessons'))
                ->icon('heroicon-o-pause-circle')->color(fn () => $this->record->content_frozen_at ? 'success' : 'warning')
                ->visible(fn () => auth()->user()->can('security.review'))
                ->requiresConfirmation()
                ->modalDescription(fn () => $this->record->content_frozen_at
                    ? __('The student can open lessons, videos and files again.')
                    : __('The student can still sign in, pay and send messages, but not open lessons, videos or files.'))
                ->action(fn () => SecurityFlagResource::setPaused($this->record, ! $this->record->content_frozen_at)),
            DeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}

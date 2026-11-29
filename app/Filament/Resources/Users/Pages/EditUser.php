<?php

namespace App\Filament\Resources\Users\Pages;

use App\Filament\Resources\SecurityFlags\SecurityFlagResource;
use App\Filament\Resources\Users\UserResource;
use App\Services\Security\Evidence;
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
            // Security plan S5: when a leaked copy points to this account, keep the evidence.
            Action::make('evidence')->label(__('Export sign-ins and opened content'))
                ->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn () => auth()->user()->can('security.review'))
                ->action(function () {
                    return app(Evidence::class)->download($this->record);
                }),
            DeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    /** @var list<string> */
    protected array $rolesBefore = [];

    protected function beforeSave(): void
    {
        $this->rolesBefore = $this->record->getRoleNames()->all();
    }

    /** Security events (Activity log → Security): who gave or took away a role. */
    protected function afterSave(): void
    {
        $after = $this->record->fresh()->getRoleNames()->all();
        $added = array_values(array_diff($after, $this->rolesBefore));
        $removed = array_values(array_diff($this->rolesBefore, $after));
        if ($added || $removed) {
            activity('security')->causedBy(auth()->user())->performedOn($this->record)
                ->withProperties(['added' => $added, 'removed' => $removed])
                ->event('roles_changed')->log('security.roles_changed');
        }
    }
}

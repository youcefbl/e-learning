<?php

namespace App\Filament\Resources\Users\RelationManagers;

use App\Models\SignIn;
use App\Models\User;
use App\Services\Auth\SignIns;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Where the user is (and was) signed in. The office signs devices out, and resets the
 * device limit when a student really changed phone (decision 59).
 */
class SignInsRelationManager extends RelationManager
{
    protected static string $relationship = 'signIns';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Sign-ins');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('users.manage') ?? false;
    }

    public function table(Table $table): Table
    {
        $signIns = app(SignIns::class);

        return $table
            ->defaultSort('created_at', 'desc')
            ->description(function () use ($signIns) {
                /** @var User $user */
                $user = $this->getOwnerRecord();
                if (! $signIns->isLimited($user)) {
                    return __('Not limited: teachers and office staff can be signed in on several devices.');
                }
                $limit = $signIns->deviceLimit();

                return $limit > 0
                    ? __('One sign-in at a time. New devices in the last 30 days: :used of :max.', ['used' => $signIns->newDevicesCount($user), 'max' => $limit])
                    : __('One sign-in at a time. No device limit.');
            })
            ->columns([
                TextColumn::make('name')->label(__('Device'))->placeholder(__('Browser'))
                    ->description(fn (SignIn $r) => $r->kind === SignIn::APP ? __('App').' · '.$r->platform : __('Website')),
                TextColumn::make('ip')->label(__('IP address'))->placeholder('—')->fontFamily('mono'),
                TextColumn::make('created_at')->label(__('Signed in'))->dateTime()->sortable(),
                TextColumn::make('last_seen_at')->label(__('Last used'))->since()->placeholder('—'),
                IconColumn::make('ended_at')->label(__('Current'))->state(fn (SignIn $r) => $r->ended_at === null)->boolean(),
                TextColumn::make('end_reason')->label(__('Ended'))->placeholder('—')
                    ->formatStateUsing(fn (?string $state) => $state ? __("sign_in_end.{$state}") : null)
                    ->description(fn (SignIn $r) => $r->ended_at?->isoFormat('lll')),
            ])
            ->filters([
                TernaryFilter::make('current')->label(__('Current'))
                    ->queries(
                        true: fn (Builder $query) => $query->whereNull('ended_at'),
                        false: fn (Builder $query) => $query->whereNotNull('ended_at'),
                    ),
            ])
            ->headerActions([
                Action::make('resetDevices')->label(__('Reset device limit'))->icon('heroicon-o-arrow-path')->color('gray')
                    ->visible(fn () => $signIns->isLimited($this->getOwnerRecord()))
                    ->requiresConfirmation()
                    ->modalDescription(__('Devices used so far stop counting, so the student can sign in on a new device. Do this when the student really changed phone or computer.'))
                    ->action(function () {
                        $user = $this->getOwnerRecord();
                        $user->forceFill(['devices_reset_at' => now()])->saveQuietly();
                        activity('security')->causedBy(auth()->user())->performedOn($user)->event('devices_reset')->log('sign_in.devices_reset');
                        Notification::make()->success()->title(__('Device limit reset'))->send();
                    }),
                Action::make('signOutEverywhere')->label(__('Sign out everywhere'))->icon('heroicon-o-arrow-right-start-on-rectangle')->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('Every website session and app of this user is signed out now.'))
                    ->action(function () use ($signIns) {
                        $user = $this->getOwnerRecord();
                        $count = $signIns->endAll($user, SignIn::SECURED);
                        $user->tokens()->delete();
                        activity('security')->causedBy(auth()->user())->performedOn($user)->event('signed_out_everywhere')->log('sign_in.signed_out_everywhere');
                        Notification::make()->success()->title(trans_choice(':count device signed out|:count devices signed out', $count, ['count' => $count]))->send();
                    }),
            ])
            ->recordActions([
                Action::make('end')->label(__('Sign out'))->color('danger')->icon('heroicon-o-arrow-right-start-on-rectangle')
                    ->visible(fn (SignIn $record) => $record->ended_at === null)
                    ->requiresConfirmation()
                    ->action(function (SignIn $record) use ($signIns) {
                        $signIns->end($record, SignIn::REVOKED);
                        activity('security')->causedBy(auth()->user())->performedOn($record)->event('revoked')->log('sign_in.revoked');
                    }),
            ]);
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}

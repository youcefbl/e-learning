<?php

namespace App\Filament\Resources\Users\Tables;

use App\Filament\Exports\UserExporter;
use Filament\Actions\EditAction;
use Filament\Actions\ExportAction;
use Filament\Actions\RestoreAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class UsersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->headerActions([
                ExportAction::make()->exporter(UserExporter::class)->label(__('Export'))->color('gray')
                    ->authorize(fn () => auth()->user()?->can('users.manage')),
            ])
            ->columns([
                // Also found by the reference code printed in video watermarks and PDF stamps (security plan S5).
                TextColumn::make('name')->label(__('Name'))->searchable(['name', 'ref_code'])->sortable(),
                TextColumn::make('email')->label(__('Email'))->searchable(),
                TextColumn::make('ref_code')->label(__('Reference'))->placeholder('—')->fontFamily('mono')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('roles.name')
                    ->label(__('Roles'))
                    ->badge()
                    ->formatStateUsing(fn (string $state) => __("role.{$state}")),
                TextColumn::make('locale')->label(__('Language'))->badge(),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
                IconColumn::make('two_factor_confirmed_at')
                    ->label(__('2FA'))
                    ->getStateUsing(fn ($record) => filled($record->two_factor_confirmed_at))
                    ->boolean(),
                TextColumn::make('last_login_at')->label(__('Last login'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('roles')->label(__('Role'))->relationship('roles', 'name')->preload(),
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make(),
                RestoreAction::make(),
            ]);
    }
}

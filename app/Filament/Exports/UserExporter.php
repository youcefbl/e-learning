<?php

namespace App\Filament\Exports;

use App\Models\User;
use Filament\Actions\Exports\ExportColumn;
use Illuminate\Database\Eloquent\Builder;

class UserExporter extends BaseExporter
{
    protected static ?string $model = User::class;

    public static function modifyQuery(Builder $query): Builder
    {
        return $query->with('roles');
    }

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('name')->label(__('Name')),
            ExportColumn::make('email')->label(__('Email')),
            ExportColumn::make('roles')->label(__('Roles'))->state(fn (User $r) => $r->roles->pluck('name')->implode(', ')),
            ExportColumn::make('locale')->label(__('Language')),
            ExportColumn::make('is_active')->label(__('Active'))->formatStateUsing(fn ($state) => $state ? __('Yes') : __('No')),
            ExportColumn::make('last_login_at')->label(__('Last login')),
        ];
    }
}

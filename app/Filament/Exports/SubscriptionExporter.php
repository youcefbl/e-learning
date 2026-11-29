<?php

namespace App\Filament\Exports;

use App\Models\Subscription;
use Filament\Actions\Exports\ExportColumn;
use Illuminate\Database\Eloquent\Builder;

class SubscriptionExporter extends BaseExporter
{
    protected static ?string $model = Subscription::class;

    public static function modifyQuery(Builder $query): Builder
    {
        return $query->with(['user', 'plan']);
    }

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('user.name')->label(__('Student')),
            ExportColumn::make('user.email')->label(__('Email')),
            ExportColumn::make('user.phone')->label(__('Phone')),
            ExportColumn::make('plan')->label(__('Plan'))->state(fn (Subscription $r) => $r->plan->translate('name')),
            ExportColumn::make('status')->label(__('Status'))->formatStateUsing(fn ($state) => __("subscription_status.{$state}")),
            ExportColumn::make('paid_until')->label(__('Paid until')),
        ];
    }
}

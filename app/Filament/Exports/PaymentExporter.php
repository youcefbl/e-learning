<?php

namespace App\Filament\Exports;

use App\Models\Payment;
use Filament\Actions\Exports\ExportColumn;
use Illuminate\Database\Eloquent\Builder;

class PaymentExporter extends BaseExporter
{
    protected static ?string $model = Payment::class;

    public static function modifyQuery(Builder $query): Builder
    {
        return $query->with(['user', 'subscription.plan', 'recorder']);
    }

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('created_at')->label(__('Date')),
            ExportColumn::make('user.name')->label(__('Student')),
            ExportColumn::make('user.email')->label(__('Email')),
            ExportColumn::make('plan')->label(__('Plan'))->state(fn (Payment $r) => $r->subscription->plan->translate('name')),
            ExportColumn::make('amount')->label(__('Amount')),
            ExportColumn::make('method')->label(__('Method'))->formatStateUsing(fn ($state) => __("payment_method.{$state}")),
            ExportColumn::make('reference')->label(__('Reference')),
            ExportColumn::make('period_start')->label(__('Period'))->state(fn (Payment $r) => $r->period_start->toDateString().' → '.$r->period_end->toDateString()),
            ExportColumn::make('recorder.name')->label(__('Recorded by')),
            ExportColumn::make('refunded_at')->label(__('Refunded')),
        ];
    }
}

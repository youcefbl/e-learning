<?php

namespace App\Filament\Resources\Subscriptions\RelationManagers;

use App\Models\Payment;
use App\Services\Subscriptions\Subscriptions;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Payments');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['recorder', 'refunder']))
            ->columns([
                TextColumn::make('paid_on')->label(__('Payment date'))->date()->sortable()
                    ->description(fn (Payment $r) => __('Recorded :date', ['date' => $r->created_at->setTimezone(config('taalim.default_timezone'))->isoFormat('lll')])),
                TextColumn::make('amount')->label(__('Amount'))->formatStateUsing(fn ($state) => number_format($state, 0, ',', ' ').' DA'),
                TextColumn::make('method')->label(__('Method'))->formatStateUsing(fn ($state) => __("payment_method.{$state}")),
                TextColumn::make('period_start')->label(__('Period'))->state(fn (Payment $r) => $r->period_start->isoFormat('ll').' → '.$r->period_end->isoFormat('ll')),
                TextColumn::make('reference')->label(__('Reference'))->placeholder('—'),
                TextColumn::make('recorder.name')->label(__('Recorded by'))->placeholder('—'),
                TextColumn::make('refunded_at')->label(__('Refunded'))->dateTime()->placeholder('—')->color('danger')
                    ->description(fn (Payment $r) => $r->refunded_at ? trim(($r->refunder?->name ?? '').' · '.$r->refund_reason, ' ·') : null),
            ])
            ->recordActions([
                Action::make('receipt')->label(__('Receipt'))->icon('heroicon-o-printer')->color('gray')
                    ->url(fn (Payment $record) => $record->receiptUrl(), shouldOpenInNewTab: true)
                    ->visible(fn (Payment $record) => $record->receipt_code !== null),
                Action::make('refund')->label(__('Refund'))->color('danger')->icon('heroicon-o-arrow-uturn-left')
                    // Own permission (admins by default): whoever takes cash should not also refund it.
                    ->visible(fn (Payment $record) => ! $record->refunded_at && auth()->user()->can('payments.refund'))
                    ->authorize(fn () => auth()->user()->can('payments.refund'))
                    ->requiresConfirmation()
                    ->modalDescription(__('The paid period is removed and later periods move back.'))
                    ->schema([TextInput::make('reason')->label(__('Reason'))->required()->maxLength(255)])
                    ->action(fn (Payment $record, array $data) => app(Subscriptions::class)->refund($record, $data['reason'], auth()->user())),
            ]);
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}

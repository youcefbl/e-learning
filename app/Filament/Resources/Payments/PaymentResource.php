<?php

namespace App\Filament\Resources\Payments;

use App\Filament\Exports\PaymentExporter;
use App\Filament\NavGroup;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Resources\Subscriptions\SubscriptionResource;
use App\Models\Payment;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ExportAction;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Every payment, for the daily cash check and exports. Read-only: payments are recorded on subscriptions. */
class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Payments;

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('Payment');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Payments');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('payments.view') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->headerActions([
                ExportAction::make()->exporter(PaymentExporter::class)->label(__('Export'))->color('gray')
                    ->authorize(fn () => auth()->user()?->can('payments.view')),
            ])
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'recorder', 'refunder', 'subscription.plan']))
            ->columns([
                TextColumn::make('created_at')->label(__('Date'))->dateTime()->sortable()
                    ->description(fn (Payment $r) => __('Receipt').' '.$r->receiptNumber()),
                // The day the student paid; the first column is when it was recorded (cash count).
                TextColumn::make('paid_on')->label(__('Payment date'))->date()->sortable(),
                TextColumn::make('user.name')->label(__('Student'))->searchable(),
                TextColumn::make('subscription.plan_id')->label(__('Plan'))->state(fn (Payment $r) => $r->subscription->plan->translate('name')),
                TextColumn::make('amount')->label(__('Amount'))->numeric(thousandsSeparator: ' ')->suffix(' DA')
                    ->summarize(Sum::make()->label(__('Total'))->query(fn ($query) => $query->whereNull('refunded_at'))->numeric(thousandsSeparator: ' ')->suffix(' DA')),
                TextColumn::make('method')->label(__('Method'))->formatStateUsing(fn ($state) => __("payment_method.{$state}"))->badge()->color('gray'),
                TextColumn::make('period_end')->label(__('Covers until'))->date(),
                TextColumn::make('reference')->label(__('Reference'))->placeholder('—')->toggleable(),
                TextColumn::make('recorder.name')->label(__('Recorded by'))->placeholder('—'),
                TextColumn::make('refunded_at')->label(__('Refunded'))->dateTime()->placeholder('—')->color('danger')->toggleable()
                    ->description(fn (Payment $r) => $r->refunder?->name),
            ])
            ->filters([
                Filter::make('date')->schema([
                    DatePicker::make('from')->label(__('From'))->default(today()),
                    DatePicker::make('until')->label(__('Until')),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
                    ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))),
                SelectFilter::make('method')->label(__('Method'))->options(collect(Payment::METHODS)->mapWithKeys(fn ($m) => [$m => __("payment_method.{$m}")])),
                SelectFilter::make('recorded_by')->label(__('Recorded by'))->relationship('recorder', 'name', fn (Builder $query) => $query->role([User::ROLE_ADMIN, User::ROLE_STAFF])),
                TernaryFilter::make('refunded')->label(__('Refunded'))->nullable()->attribute('refunded_at'),
            ])
            ->recordActions([
                Action::make('receipt')->label(__('Receipt'))->icon('heroicon-o-printer')->color('gray')
                    ->url(fn (Payment $r) => $r->receiptUrl(), shouldOpenInNewTab: true)
                    ->visible(fn (Payment $r) => $r->receipt_code !== null),
                Action::make('open')->label(__('Subscription'))->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                    ->url(fn (Payment $r) => SubscriptionResource::getUrl('view', ['record' => $r->subscription_id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListPayments::route('/')];
    }
}

<?php

namespace App\Filament\Resources\SubscriptionRequests;

use App\Filament\NavGroup;
use App\Filament\Resources\SubscriptionRequests\Pages\ListSubscriptionRequests;
use App\Filament\Resources\Subscriptions\PaymentForm;
use App\Models\Subscription;
use App\Models\SubscriptionRequest;
use App\Services\Subscriptions\Subscriptions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Students who asked for a plan in the app and still need to pay at the office. */
class SubscriptionRequestResource extends Resource
{
    protected static ?string $model = SubscriptionRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Payments;

    protected static ?int $navigationSort = 5;

    public static function getModelLabel(): string
    {
        return __('Subscription request');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Subscription requests');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('payments.view') ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = SubscriptionRequest::query()->where('status', 'open')->count();

        return $n ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'plan']))
            ->columns([
                TextColumn::make('created_at')->label(__('Date'))->since()->sortable(),
                TextColumn::make('user.name')->label(__('Student'))->searchable()->description(fn (SubscriptionRequest $r) => $r->user->phone ?: $r->user->email),
                TextColumn::make('plan_id')->label(__('Plan'))->state(fn (SubscriptionRequest $r) => $r->plan->translate('name').' — '.number_format($r->plan->price, 0, ',', ' ').' DA'),
                TextColumn::make('message')->label(__('Message'))->limit(60)->placeholder('—')->wrap(),
                TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn ($state) => __("request_status.{$state}"))
                    ->color(fn ($state) => ['open' => 'warning', 'handled' => 'success', 'cancelled' => 'gray'][$state] ?? 'gray'),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options(collect(['open', 'handled', 'cancelled'])->mapWithKeys(fn ($s) => [$s => __("request_status.{$s}")]))->default('open'),
            ])
            ->recordActions([
                // Reuses the student's latest subscription for this plan; a new one is only saved
                // together with the payment (not when the form opens).
                PaymentForm::action('recordPayment', fn (SubscriptionRequest $r, bool $persist) => Subscription::query()
                    ->where('user_id', $r->user_id)->where('plan_id', $r->plan_id)->whereIn('status', ['pending', 'active', 'cancelled', 'expired'])
                    ->latest()->first() ?? ($persist
                        ? app(Subscriptions::class)->create($r->user, $r->plan, auth()->user())
                        : (new Subscription(['user_id' => $r->user_id, 'plan_id' => $r->plan_id]))->setRelation('plan', $r->plan)))
                    ->visible(fn (SubscriptionRequest $r) => $r->status === 'open'),
                Action::make('dismiss')->label(__('Dismiss'))->color('gray')
                    ->visible(fn (SubscriptionRequest $r) => $r->status === 'open')
                    ->requiresConfirmation()
                    ->action(fn (SubscriptionRequest $r) => $r->update(['status' => 'cancelled', 'handled_by' => auth()->id(), 'handled_at' => now()])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListSubscriptionRequests::route('/')];
    }
}

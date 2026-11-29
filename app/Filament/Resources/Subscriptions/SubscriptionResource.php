<?php

namespace App\Filament\Resources\Subscriptions;

use App\Filament\Exports\SubscriptionExporter;
use App\Filament\NavGroup;
use App\Filament\Resources\Subscriptions\Pages\CreateSubscription;
use App\Filament\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Filament\Resources\Subscriptions\Pages\ViewSubscription;
use App\Filament\Resources\Subscriptions\RelationManagers\PaymentsRelationManager;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Subscriptions\Subscriptions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ExportAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class SubscriptionResource extends Resource
{
    protected static ?string $model = Subscription::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Payments;

    protected static ?int $navigationSort = 10;

    public static function getModelLabel(): string
    {
        return __('Subscription');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Subscriptions');
    }

    public static function statusColor(string $status): string
    {
        return ['active' => 'success', 'pending' => 'warning', 'cancelled' => 'gray', 'expired' => 'danger'][$status] ?? 'gray';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                Select::make('user_id')->label(__('Student'))
                    ->relationship('user', 'name', fn (Builder $query) => $query->role(User::ROLE_STUDENT))
                    ->getOptionLabelFromRecordUsing(fn (User $record) => "{$record->name} ({$record->email})")
                    ->searchable(['name', 'email', 'phone'])->required(),
                Select::make('plan_id')->label(__('Plan'))
                    ->relationship('plan', 'id', fn (Builder $query) => $query->where('is_active', true)->orderBy('sort'))
                    ->getOptionLabelFromRecordUsing(fn ($record) => $record->translate('name').' — '.number_format($record->price, 0, ',', ' ').' DA')
                    ->required(),
                Textarea::make('note')->label(__('Internal note'))->rows(2)->columnSpanFull(),
            ]),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(4)->columnSpanFull()->schema([
                TextEntry::make('user.name')->label(__('Student')),
                TextEntry::make('plan_id')->label(__('Plan'))->state(fn (Subscription $r) => $r->plan->translate('name')),
                TextEntry::make('status')->label(__('Status'))->badge()->formatStateUsing(fn ($state) => __("subscription_status.{$state}"))->color(fn ($state) => static::statusColor($state)),
                TextEntry::make('paid_until')->label(__('Paid until'))->date()->placeholder('—'),
                TextEntry::make('note')->label(__('Internal note'))->columnSpanFull()->placeholder('—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->headerActions([
                ExportAction::make()->exporter(SubscriptionExporter::class)->label(__('Export'))->color('gray')
                    ->authorize(fn () => auth()->user()?->can('payments.view')),
            ])
            ->defaultSort('updated_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['user', 'plan']))
            ->columns([
                TextColumn::make('user.name')->label(__('Student'))->searchable()->description(fn (Subscription $r) => $r->user->email),
                TextColumn::make('plan_id')->label(__('Plan'))->state(fn (Subscription $r) => $r->plan->translate('name')),
                TextColumn::make('status')->label(__('Status'))->badge()->formatStateUsing(fn ($state) => __("subscription_status.{$state}"))->color(fn ($state) => static::statusColor($state)),
                TextColumn::make('paid_until')->label(__('Paid until'))->date()->sortable()->placeholder('—')
                    ->description(fn (Subscription $r) => $r->isCurrent() ? trans_choice(':count day left|:count days left', $d = (int) today(config('taalim.default_timezone'))->diffInDays($r->paid_until), ['count' => $d]) : null),
                TextColumn::make('updated_at')->label(__('Updated'))->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options(collect(['pending', 'active', 'cancelled', 'expired'])->mapWithKeys(fn ($s) => [$s => __("subscription_status.{$s}")])),
                SelectFilter::make('plan_id')->label(__('Plan'))->relationship('plan', 'id')->getOptionLabelFromRecordUsing(fn ($record) => $record->translate('name')),
                Filter::make('expiring')->label(__('Ends within 7 days'))
                    ->query(fn (Builder $query) => $query->where('status', Subscription::ACTIVE)
                        ->whereBetween('paid_until', [today(config('taalim.default_timezone'))->toDateString(), today(config('taalim.default_timezone'))->addDays(7)->toDateString()])),
            ])
            ->recordActions([
                PaymentForm::action('recordPayment', fn (Subscription $r) => $r),
                ViewAction::make(),
            ]);
    }

    public static function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label(__('Stop renewing'))
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription(__('The student keeps access until the paid date.'))
            ->visible(fn (Subscription $record) => in_array($record->status, [Subscription::ACTIVE, Subscription::PENDING], true))
            ->authorize(fn () => auth()->user()->can('payments.record'))
            ->action(fn (Subscription $record) => app(Subscriptions::class)->cancel($record));
    }

    public static function getRelations(): array
    {
        return [PaymentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSubscriptions::route('/'),
            'create' => CreateSubscription::route('/create'),
            'view' => ViewSubscription::route('/{record}'),
        ];
    }
}

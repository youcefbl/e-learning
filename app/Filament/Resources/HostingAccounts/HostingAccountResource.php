<?php

namespace App\Filament\Resources\HostingAccounts;

use App\Filament\NavGroup;
use App\Filament\Resources\HostingAccounts\Pages\CreateHostingAccount;
use App\Filament\Resources\HostingAccounts\Pages\EditHostingAccount;
use App\Filament\Resources\HostingAccounts\Pages\ListHostingAccounts;
use App\Models\HostingAccount;
use App\Models\User;
use App\Services\Live\Providers;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Zoom and Google accounts used to host live classes. */
class HostingAccountResource extends Resource
{
    protected static ?string $model = HostingAccount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedVideoCamera;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Live;

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('Hosting account');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Hosting accounts');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('live.manage_accounts') ?? false;
    }

    public static function canCreate(): bool
    {
        return static::canViewAny();
    }

    public static function canEdit($record): bool
    {
        return static::canViewAny();
    }

    public static function canDelete($record): bool
    {
        return static::canViewAny() && ! $record->liveClasses()->exists();
    }

    public static function form(Schema $schema): Schema
    {
        $requiredFor = fn (string $provider) => fn (string $operation, Get $get) => $operation === 'create' && $get('provider') === $provider;
        $keepIfEmpty = fn (string $operation) => $operation === 'edit' ? __('Leave empty to keep the saved value.') : null;

        return $schema->components([
            Section::make()->columns(2)->columnSpanFull()->schema([
                Select::make('provider')->label(__('Service'))->options([
                    'zoom' => 'Zoom',
                    'google' => 'Google Meet',
                    'fake' => __('Test (no real meeting)'),
                ])->required()->live()->disabledOn('edit'),
                TextInput::make('label')->label(__('Name'))->required()->maxLength(100)->placeholder(__('e.g. School Zoom 1')),
                Select::make('owner_user_id')->label(__('Belongs to'))
                    ->relationship('owner', 'name', fn (Builder $query) => $query->role(User::ROLE_TEACHER))
                    ->placeholder(__('The school (all teachers can use it)'))->searchable()->preload(),
                TextInput::make('capacity')->label(__('Participants allowed'))->integer()->minValue(2)->maxValue(10000)->default(100)->required()
                    ->helperText(__('From the Zoom or Google plan (e.g. 100 for Zoom Pro).')),
                Toggle::make('is_default')->label(__('Default account')),
                Toggle::make('is_active')->label(__('Active'))->default(true),
            ]),
            Section::make('Zoom')->columns(2)->columnSpanFull()->visible(fn (Get $get) => $get('provider') === 'zoom')->schema([
                Text::make(__('Create a "Server-to-Server OAuth" app in the Zoom App Marketplace with the meeting, report and user scopes, then copy its credentials here.'))->columnSpanFull(),
                TextInput::make('credentials.account_id')->label('Account ID')->required($requiredFor('zoom'))->dehydrated(fn ($state) => filled($state)),
                TextInput::make('credentials.client_id')->label('Client ID')->required($requiredFor('zoom'))->dehydrated(fn ($state) => filled($state)),
                TextInput::make('credentials.client_secret')->label('Client secret')->password()->revealable()
                    ->required($requiredFor('zoom'))->dehydrated(fn ($state) => filled($state))->helperText($keepIfEmpty),
                TextInput::make('host')->label(__('Host user (Zoom email)'))->email()->helperText(__('The licensed Zoom user who hosts the meetings.')),
            ]),
            Section::make('Google Meet')->columns(2)->columnSpanFull()->visible(fn (Get $get) => $get('provider') === 'google')->schema([
                Text::make(__('Use a Google Cloud service account with domain-wide delegation in your Google Workspace (scopes: calendar.events, meetings.space.readonly).'))->columnSpanFull(),
                TextInput::make('credentials.client_email')->label(__('Service account email'))->email()->required($requiredFor('google'))->dehydrated(fn ($state) => filled($state)),
                TextInput::make('host')->label(__('Organiser (Workspace email)'))->email()->required(fn (Get $get) => $get('provider') === 'google'),
                Textarea::make('credentials.private_key')->label(__('Private key (from the JSON key file)'))->rows(4)->columnSpanFull()
                    ->required($requiredFor('google'))->dehydrated(fn ($state) => filled($state))->helperText($keepIfEmpty),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('owner'))
            ->columns([
                TextColumn::make('label')->label(__('Name'))->searchable(),
                TextColumn::make('provider')->label(__('Service'))->badge()->formatStateUsing(fn ($state) => ['zoom' => 'Zoom', 'google' => 'Google Meet', 'fake' => __('Test')][$state] ?? $state),
                TextColumn::make('owner.name')->label(__('Belongs to'))->placeholder(__('School')),
                TextColumn::make('capacity')->label(__('Participants allowed'))->numeric(),
                TextColumn::make('status')->label(__('Connection'))->badge()
                    ->formatStateUsing(fn ($state) => __("hosting_status.{$state}"))
                    ->color(fn ($state) => ['connected' => 'success', 'error' => 'danger'][$state] ?? 'gray')
                    ->description(fn (HostingAccount $r) => $r->status === 'error' ? str($r->last_error)->limit(80) : $r->last_checked_at?->diffForHumans()),
                IconColumn::make('is_default')->label(__('Default'))->boolean(),
            ])
            ->recordActions([static::testAction(), EditAction::make()]);
    }

    public static function testAction(): Action
    {
        return Action::make('test')->label(__('Test connection'))->icon(Heroicon::OutlinedSignal)->color('gray')
            ->action(function (HostingAccount $record) {
                try {
                    app(Providers::class)->for($record->provider)->check($record);
                    $record->update(['status' => 'connected', 'last_error' => null, 'last_checked_at' => now()]);
                    Notification::make()->success()->title(__('Connected'))->send();
                } catch (\Throwable $e) {
                    $record->update(['status' => 'error', 'last_error' => mb_substr($e->getMessage(), 0, 1000), 'last_checked_at' => now()]);
                    Notification::make()->danger()->title(__('Connection failed'))->body($e->getMessage())->persistent()->send();
                }
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListHostingAccounts::route('/'),
            'create' => CreateHostingAccount::route('/create'),
            'edit' => EditHostingAccount::route('/{record}/edit'),
        ];
    }
}

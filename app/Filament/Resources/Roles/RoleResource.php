<?php

namespace App\Filament\Resources\Roles;

use App\Filament\NavGroup;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;
use UnitEnum;

class RoleResource extends Resource
{
    protected static ?string $model = Role::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Administration;

    protected static ?int $navigationSort = 20;

    public static function getModelLabel(): string
    {
        return __('Role');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Roles');
    }

    /** Permissions grouped by area: ['orders' => ['orders.view', ...], ...] */
    public static function permissionGroups(): Collection
    {
        return collect(config('taalim.permissions'))->groupBy(fn (string $p) => explode('.', $p)[0]);
    }

    public static function form(Schema $schema): Schema
    {
        $sections = static::permissionGroups()->map(
            fn (Collection $permissions, string $area) => CheckboxList::make("permission_groups.{$area}")
                ->label(__("perm_area.{$area}"))
                ->options($permissions->mapWithKeys(fn ($p) => [$p => __("perm.{$p}")])->all())
                ->bulkToggleable()
                ->columns(2)
        )->values()->all();

        return $schema->components([
            Section::make()
                ->columnSpanFull()
                ->schema([
                    TextInput::make('name')
                        ->label(__('Name'))
                        ->required()
                        ->maxLength(50)
                        ->alphaDash()
                        ->unique(ignoreRecord: true)
                        ->disabled(fn (?Role $record) => $record && array_key_exists($record->name, config('taalim.roles'))),
                ]),
            Section::make(__('Permissions'))
                ->columnSpanFull()
                ->columns(3)
                ->schema($sections),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('Name'))
                    ->formatStateUsing(fn (string $state) => __("role.{$state}")),
                TextColumn::make('permissions_count')->label(__('Permissions'))->counts('permissions'),
                TextColumn::make('users_count')->label(__('Users'))->counts('users'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('guard_name', 'web');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }
}

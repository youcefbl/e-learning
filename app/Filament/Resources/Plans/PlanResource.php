<?php

namespace App\Filament\Resources\Plans;

use App\Filament\NavGroup;
use App\Filament\Resources\Plans\Pages\CreatePlan;
use App\Filament\Resources\Plans\Pages\EditPlan;
use App\Filament\Resources\Plans\Pages\ListPlans;
use App\Models\Plan;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class PlanResource extends Resource
{
    protected static ?string $model = Plan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Payments;

    protected static ?int $navigationSort = 30;

    public static function getModelLabel(): string
    {
        return __('Plan');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Plans');
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('plans.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        $locales = config('taalim.locales');

        return $schema->components([
            Tabs::make('texts')->columnSpanFull()->tabs(collect($locales)->map(fn ($l, $code) => Tab::make($l['name'])->schema([
                TextInput::make("name.{$code}")->label(__('Name'))->maxLength(80)->required($code === setting('site.default_locale'))->extraInputAttributes(['dir' => $l['dir']]),
                Textarea::make("description.{$code}")->label(__('Description'))->rows(2)->maxLength(300)->extraInputAttributes(['dir' => $l['dir']]),
            ]))->values()->all()),
            Section::make()->columns(3)->columnSpanFull()->schema([
                TextInput::make('price')->label(__('Price (DA)'))->integer()->minValue(0)->maxValue(10_000_000)->required()->suffix('DA'),
                TextInput::make('duration_months')->label(__('Length (months)'))->integer()->minValue(1)->maxValue(36)->required()->default(1),
                TextInput::make('sort')->label(__('Order'))->integer()->default(0),
                Radio::make('scope')->label(__('Courses included'))->options([
                    Plan::SCOPE_ALL => __('All courses'),
                    Plan::SCOPE_SELECTED => __('Only the courses below'),
                ])->default(Plan::SCOPE_ALL)->live()->required(),
                Select::make('courses')->label(__('Courses'))->relationship('courses', 'slug')
                    ->getOptionLabelFromRecordUsing(fn ($record) => $record->translate('title'))
                    ->multiple()->preload()->columnSpan(2)
                    ->visible(fn (Get $get) => $get('scope') === Plan::SCOPE_SELECTED)
                    ->required(fn (Get $get) => $get('scope') === Plan::SCOPE_SELECTED),
                Toggle::make('is_active')->label(__('Offered to students'))->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                TextColumn::make('name')->label(__('Name'))->state(fn (Plan $r) => $r->translate('name')),
                TextColumn::make('price')->label(__('Price'))->formatStateUsing(fn ($state) => number_format($state, 0, ',', ' ').' DA'),
                TextColumn::make('duration_months')->label(__('Length'))->formatStateUsing(fn ($state) => trans_choice(':count month|:count months', $state, ['count' => $state])),
                TextColumn::make('scope')->label(__('Courses included'))->formatStateUsing(fn ($state) => $state === Plan::SCOPE_ALL ? __('All courses') : __('Selected courses')),
                IconColumn::make('is_active')->label(__('Offered'))->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPlans::route('/'),
            'create' => CreatePlan::route('/create'),
            'edit' => EditPlan::route('/{record}/edit'),
        ];
    }
}

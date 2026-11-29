<?php

namespace App\Filament\Resources\Activities;

use App\Filament\Exports\ActivityExporter;
use App\Filament\NavGroup;
use App\Filament\Resources\Activities\Pages\ListActivities;
use BackedEnum;
use Filament\Actions\ExportAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\KeyValueEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Models\Activity;
use UnitEnum;

class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = NavGroup::Administration;

    protected static ?int $navigationSort = 40;

    public static function getModelLabel(): string
    {
        return __('Activity');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Activity log');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('created_at')->label(__('Date'))->dateTime(),
            TextEntry::make('causer.name')->label(__('User'))->placeholder(__('System')),
            TextEntry::make('description')->label(__('Action')),
            TextEntry::make('subject_type')->label(__('Record'))
                ->formatStateUsing(fn ($state, Activity $record) => class_basename($state).' #'.$record->subject_id),
            KeyValueEntry::make('properties.old')->label(__('Before'))->columnSpanFull()
                ->getStateUsing(fn (Activity $record) => static::flatten($record->properties['old'] ?? [])),
            KeyValueEntry::make('properties.attributes')->label(__('After'))->columnSpanFull()
                ->getStateUsing(fn (Activity $record) => static::flatten($record->properties['attributes'] ?? $record->properties->except('old')->all())),
        ]);
    }

    /** @return array<string, string> */
    protected static function flatten(mixed $values): array
    {
        return collect($values ?? [])
            ->map(fn ($v) => is_scalar($v) || $v === null ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE))
            ->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->headerActions([
                ExportAction::make()->exporter(ActivityExporter::class)->label(__('Export'))->color('gray')
                    ->authorize(fn () => auth()->user()?->can('audit.view')),
            ])
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('causer'))
            ->columns([
                TextColumn::make('created_at')->label(__('Date'))->dateTime()->sortable(),
                TextColumn::make('causer.name')->label(__('User'))->placeholder(__('System')),
                // Known events in words ("Signed in", "Payment refunded"); others as recorded.
                TextColumn::make('description')->label(__('Action'))->searchable()
                    ->formatStateUsing(fn (string $state) => ($label = __("activity.{$state}")) !== "activity.{$state}" ? $label : $state),
                TextColumn::make('subject_type')->label(__('Record'))
                    ->formatStateUsing(fn ($state, Activity $record) => class_basename($state).' #'.$record->subject_id),
                TextColumn::make('event')->label(__('Event'))->badge(),
            ])
            ->filters([
                SelectFilter::make('subject_type')
                    ->label(__('Record type'))
                    ->options(fn () => Activity::query()->distinct()->pluck('subject_type')
                        ->filter()->mapWithKeys(fn ($t) => [$t => class_basename($t)])->all()),
                SelectFilter::make('event')->label(__('Event'))->options([
                    'created' => 'created', 'updated' => 'updated', 'deleted' => 'deleted',
                ]),
                Filter::make('date')
                    ->schema([
                        DatePicker::make('from')->label(__('From')),
                        DatePicker::make('until')->label(__('Until')),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListActivities::route('/'),
        ];
    }
}

<?php

namespace App\Filament\Exports;

use Filament\Actions\Exports\ExportColumn;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Models\Activity;

class ActivityExporter extends BaseExporter
{
    protected static ?string $model = Activity::class;

    public static function modifyQuery(Builder $query): Builder
    {
        return $query->with('causer');
    }

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('created_at')->label(__('Date')),
            ExportColumn::make('causer.name')->label(__('User')),
            ExportColumn::make('description')->label(__('Action')),
            ExportColumn::make('event')->label(__('Event')),
            ExportColumn::make('subject_type')->label(__('Record type'))->formatStateUsing(fn ($state) => $state ? class_basename($state) : null),
            ExportColumn::make('subject_id')->label('ID'),
            ExportColumn::make('properties')->label(__('After'))->formatStateUsing(fn ($state) => json_encode($state, JSON_UNESCAPED_UNICODE)),
        ];
    }
}

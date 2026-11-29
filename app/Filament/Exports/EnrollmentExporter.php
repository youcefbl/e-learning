<?php

namespace App\Filament\Exports;

use App\Models\Enrollment;
use Filament\Actions\Exports\ExportColumn;
use Illuminate\Database\Eloquent\Builder;

class EnrollmentExporter extends BaseExporter
{
    protected static ?string $model = Enrollment::class;

    public static function modifyQuery(Builder $query): Builder
    {
        return $query->with(['user', 'course', 'group']);
    }

    public static function getColumns(): array
    {
        return [
            ExportColumn::make('user.name')->label(__('Student')),
            ExportColumn::make('user.email')->label(__('Email')),
            ExportColumn::make('course')->label(__('Course'))->state(fn (Enrollment $r) => $r->course->translate('title')),
            ExportColumn::make('group.name')->label(__('Group')),
            ExportColumn::make('progress_percent')->label(__('Progress')),
            ExportColumn::make('last_activity_at')->label(__('Last activity')),
            ExportColumn::make('completed_at')->label(__('Completed')),
        ];
    }
}

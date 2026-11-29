<?php

namespace App\Filament\Resources\Users\RelationManagers;

use App\Models\ContentAccess;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** What the student opened, newest first (security plan S3): the evidence when content leaks. */
class ContentAccessRelationManager extends RelationManager
{
    protected static string $relationship = 'contentAccess';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Opened content');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('security.review') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['course', 'lesson', 'media']))
            ->columns([
                TextColumn::make('created_at')->label(__('Date'))->dateTime()->sortable(),
                TextColumn::make('kind')->label(__('What'))->badge()->formatStateUsing(fn ($state) => __("content_kind.{$state}"))
                    ->color(fn ($state) => $state === ContentAccess::LIMIT ? 'danger' : 'gray'),
                TextColumn::make('lesson.title')->label(__('Lesson'))->placeholder('—')->wrap()
                    ->description(fn (ContentAccess $r) => $r->course?->translate('title')),
                TextColumn::make('media.original_name')->label(__('File'))->placeholder('—')->limit(40),
                TextColumn::make('ip')->label(__('IP address'))->placeholder('—')->fontFamily('mono'),
            ])
            ->filters([
                SelectFilter::make('kind')->label(__('What'))->options(collect([ContentAccess::LESSON, ContentAccess::VIDEO, ContentAccess::PDF, ContentAccess::DOWNLOAD, ContentAccess::LIMIT])
                    ->mapWithKeys(fn ($k) => [$k => __("content_kind.{$k}")])),
            ]);
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}

<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Enums\CourseStatus;
use App\Filament\Resources\Courses\CourseResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListCourses extends ListRecords
{
    protected static string $resource = CourseResource::class;

    public function getTabs(): array
    {
        return [
            'review' => Tab::make(__('To review'))->modifyQueryUsing(fn (Builder $query) => $query->where('status', CourseStatus::Review)),
            'published' => Tab::make(__('Published'))->modifyQueryUsing(fn (Builder $query) => $query->where('status', CourseStatus::Published)),
            'draft' => Tab::make(__('Drafts'))->modifyQueryUsing(fn (Builder $query) => $query->where('status', CourseStatus::Draft)),
            'all' => Tab::make(__('All')),
        ];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'review';
    }
}

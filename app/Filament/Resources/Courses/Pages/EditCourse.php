<?php

namespace App\Filament\Resources\Courses\Pages;

use App\Filament\Resources\Courses\CourseResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditCourse extends EditRecord
{
    protected static string $resource = CourseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CourseResource::publishAction(),
            CourseResource::rejectAction(),
            CourseResource::archiveAction(),
            DeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        // The main teacher is always one of the course's teachers.
        $this->record->teachers()->syncWithoutDetaching([$this->record->owner_id]);
    }
}

<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum CourseLevel: string implements HasLabel
{
    case Beginner = 'beginner';
    case Intermediate = 'intermediate';
    case Advanced = 'advanced';
    case AllLevels = 'all';

    public function getLabel(): string
    {
        return __("course_level.{$this->value}");
    }
}

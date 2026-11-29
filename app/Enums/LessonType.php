<?php

namespace App\Enums;

enum LessonType: string
{
    case Text = 'text';
    case Video = 'video';
    case Pdf = 'pdf';
    case Mixed = 'mixed';
}

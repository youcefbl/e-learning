<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['user_id', 'lesson_id', 'course_id', 'position_seconds', 'completed_at'])]
class LessonProgress extends Model
{
    protected $table = 'lesson_progress';

    protected $attributes = ['position_seconds' => 0, 'completed_at' => null];

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }
}

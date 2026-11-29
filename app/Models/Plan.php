<?php

namespace App\Models;

use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description', 'price', 'duration_months', 'scope', 'is_active', 'sort'])]
class Plan extends Model
{
    use HasTranslations;

    public const SCOPE_ALL = 'all';

    public const SCOPE_SELECTED = 'selected';

    protected $attributes = ['scope' => self::SCOPE_ALL, 'is_active' => true, 'sort' => 0, 'description' => null];

    protected function casts(): array
    {
        return ['name' => 'array', 'description' => 'array', 'is_active' => 'boolean', 'price' => 'integer', 'duration_months' => 'integer'];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function courses(): BelongsToMany
    {
        return $this->belongsToMany(Course::class, 'plan_course');
    }

    public function covers(Course $course): bool
    {
        return $this->scope === self::SCOPE_ALL || $this->courses()->whereKey($course->id)->exists();
    }
}

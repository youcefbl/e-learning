<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['provider', 'label', 'owner_user_id', 'credentials', 'host', 'capacity', 'status', 'last_error', 'last_checked_at', 'is_default', 'is_active'])]
#[Hidden(['credentials'])]
class HostingAccount extends Model
{
    public const PROVIDERS = ['zoom', 'google', 'fake'];

    protected $attributes = ['status' => 'unchecked', 'capacity' => 100, 'is_default' => false, 'is_active' => true, 'last_error' => null, 'last_checked_at' => null, 'owner_user_id' => null, 'host' => null];

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'is_default' => 'boolean', 'is_active' => 'boolean', 'last_checked_at' => 'datetime'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function liveClasses(): HasMany
    {
        return $this->hasMany(LiveClass::class);
    }

    public function credential(string $key): ?string
    {
        return $this->credentials[$key] ?? null;
    }
}

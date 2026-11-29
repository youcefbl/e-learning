<?php

namespace App\Services\Settings;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Key/value settings cached as one array. Defaults come from config('taalim.settings'). */
class Settings
{
    public const CACHE_KEY = 'taalim.settings.v1';

    /** @var array<string, mixed>|null */
    protected ?array $stored = null;

    public function get(string $key, mixed $default = null): mixed
    {
        $stored = $this->stored();

        if (array_key_exists($key, $stored) && $stored[$key] !== null) {
            return $stored[$key];
        }

        return $default ?? (config('taalim.settings')[$key] ?? null);
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return collect(array_keys(config('taalim.settings')))->mapWithKeys(fn ($k) => [$k => $this->get($k)])->all();
    }

    /** @param  array<string, mixed>  $values */
    public function set(array $values): void
    {
        DB::transaction(function () use ($values) {
            foreach ($values as $key => $value) {
                Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
            }
        });

        $this->flush();
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->stored = null;
    }

    protected function stored(): array
    {
        if ($this->stored !== null) {
            return $this->stored;
        }

        try {
            return $this->stored = Cache::rememberForever(self::CACHE_KEY, fn () => Setting::query()->pluck('value', 'key')->all());
        } catch (\Throwable $e) {
            if (! Schema::hasTable('settings')) {
                return $this->stored = [];
            }
            throw $e;
        }
    }
}

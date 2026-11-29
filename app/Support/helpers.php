<?php

use App\Services\Settings\Settings;

if (! function_exists('setting')) {
    function setting(string $key, mixed $default = null): mixed
    {
        return app(Settings::class)->get($key, $default);
    }
}

if (! function_exists('setting_set')) {
    /** @param  array<string, mixed>  $values */
    function setting_set(array $values): void
    {
        app(Settings::class)->set($values);
    }
}

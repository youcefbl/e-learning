<?php

use Symfony\Component\Finder\Finder;

/** Every __('...') string in the backend has an Arabic and a French translation. */
it('has no missing backend translations', function (string $locale) {
    $translations = json_decode(file_get_contents(lang_path("{$locale}.json")), true);
    $missing = [];

    $files = Finder::create()->files()->name('*.php')->in([app_path(), resource_path('views'), config_path()]);
    foreach ($files as $file) {
        preg_match_all("/(?:__|trans_choice)\\(\\s*'((?:[^'\\\\]|\\\\.)*)'/", $file->getContents(), $matches);
        foreach ($matches[1] as $key) {
            $key = str_replace("\\'", "'", $key);
            // Keys with a file prefix (validation.required, auth.failed) live in lang/{locale}/*.php.
            if (preg_match('/^[a-z_]+\.[a-z_]+$/', $key) && ! str_starts_with($key, 'role.') && ! str_starts_with($key, 'perm')) {
                continue;
            }
            if (str_contains($key, '{')) {
                continue;
            }
            if (! array_key_exists($key, $translations)) {
                $missing[] = $key.'  ('.$file->getRelativePathname().')';
            }
        }
    }

    foreach (config('taalim.permissions') as $p) {
        foreach (["perm.{$p}", 'perm_area.'.explode('.', $p)[0]] as $key) {
            if (! array_key_exists($key, $translations)) {
                $missing[] = $key;
            }
        }
    }
    foreach (array_keys(config('taalim.roles')) as $role) {
        if (! array_key_exists("role.{$role}", $translations)) {
            $missing[] = "role.{$role}";
        }
    }

    expect(array_unique($missing))->toBe([]);
})->with(['ar', 'fr']);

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

it('shows English text to English users, never another language', function () {
    // English strings are their own keys: anything missing from lang/en.json must fall back to
    // English, not to French or Arabic.
    app()->setLocale('en');

    expect(__('Payment date'))->toBe('Payment date')
        ->and(trans_choice(':count month per period|:count months per period', 12, ['count' => 12]))->toBe('12 months per period')
        ->and(__('validation.required', ['attribute' => 'email']))->toBe('The email field is required.');
});

it('shows school content in French to English readers when there is no English version', function () {
    app()->setLocale('en');
    $plan = plan(['name' => ['ar' => 'شهري', 'fr' => 'Mensuel']]);

    expect($plan->fresh()->translate('name'))->toBe('Mensuel');
});

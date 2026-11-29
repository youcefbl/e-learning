<?php

use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;
use Illuminate\Support\Facades\Route;

/*
| docs/openapi.json is what the mobile developers read. It must match the code:
| after changing the API run `php artisan scramble:export --path=docs/openapi.json`.
*/

function currentSpec(): array
{
    return json_decode(json_encode(app(Generator::class)(Scramble::getGeneratorConfig('default'))), true);
}

it('documents every /api/v1 route', function () {
    $documented = collect(currentSpec()['paths'])->keys()->map(fn ($p) => preg_replace('/\{[^}]+\}/', '{}', $p));

    $missing = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => str_starts_with($r->uri(), 'api/v1/'))
        ->map(fn ($r) => preg_replace('/\{[^}]+\}/', '{}', substr($r->uri(), 3)))
        ->reject(fn ($uri) => $documented->contains($uri))
        ->values();

    expect($missing->all())->toBe([]);
});

it('has an up-to-date docs/openapi.json', function () {
    $committed = json_decode(file_get_contents(base_path('docs/openapi.json')), true);

    expect(array_keys($committed['paths']))->toEqualCanonicalizing(array_keys(currentSpec()['paths']));
});

it('serves the docs only to admins outside local', function () {
    app()->detectEnvironment(fn () => 'production');
    $this->get('/docs/api')->assertForbidden();
    $this->actingAs(userWithRole('admin'))->get('/docs/api')->assertOk();
});

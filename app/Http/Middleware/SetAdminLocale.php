<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Admin language: the user's saved locale, else the session choice, else the site default. */
class SetAdminLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locales = array_keys(config('taalim.locales'));
        $locale = $request->user()?->locale
            ?? $request->session()->get('admin_locale')
            ?? setting('site.default_locale');

        if (in_array($locale, $locales, true)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}

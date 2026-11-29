<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Language: ?lang, then the signed-in user's choice, then Accept-Language, then the site default. */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $supported = array_keys(config('taalim.locales'));

        $locale = collect([
            $request->query('lang'),
            // The sanctum guard sees both the session user and token users.
            $request->user('sanctum')?->locale,
            $request->hasSession() ? $request->session()->get('locale') : null,
            // getPreferredLanguage() returns the first supported value when nothing matches,
            // so only ask it when the header was sent.
            $request->headers->has('Accept-Language') ? $request->getPreferredLanguage($supported) : null,
        ])->first(fn ($l) => is_string($l) && in_array($l, $supported, true));

        // A language picked with ?lang on the public site sticks for the visit.
        if ($request->hasSession() && in_array($request->query('lang'), $supported, true)) {
            $request->session()->put('locale', $request->query('lang'));
        }

        app()->setLocale($locale ?? setting('site.default_locale', config('app.locale')));

        $response = $next($request);
        $response->headers->set('Content-Language', app()->getLocale());

        return $response;
    }
}

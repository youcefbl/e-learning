<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/** Serves the SPA shell for every /app/* path; React Router takes over in the browser. */
class SpaController extends Controller
{
    public function __invoke(): Response
    {
        $locale = app()->getLocale();

        return response()
            ->view('app', [
                'locale' => $locale,
                'dir' => config("taalim.locales.{$locale}.dir", 'rtl'),
            ])
            ->header('Cache-Control', 'no-store');
    }
}

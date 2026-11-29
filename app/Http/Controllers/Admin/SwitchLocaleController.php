<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SwitchLocaleController extends Controller
{
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        abort_unless(array_key_exists($locale, config('taalim.locales')), 404);

        $request->session()->put('admin_locale', $locale);
        $request->user()?->forceFill(['locale' => $locale])->save();

        // Only go back to a page of this site (the Referer header is client-controlled).
        $previous = url()->previous();
        $sameHost = parse_url($previous, PHP_URL_HOST) === $request->getHost();

        return redirect()->to($sameHost ? $previous : url('/admin'));
    }
}

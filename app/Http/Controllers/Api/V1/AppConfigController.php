<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Payments\PaymentGateway;
use App\Services\Security\Turnstile;
use Illuminate\Http\JsonResponse;

/**
 * @tags App
 */
class AppConfigController extends Controller
{
    /**
     * Settings the apps need before sign-in: languages, features, minimum app version, real-time server.
     *
     * @unauthenticated
     */
    public function __invoke(): JsonResponse
    {
        $locales = collect(config('taalim.locales'))->only(setting('site.locales'));

        return response()->json([
            'name' => setting('site.name'),
            'default_locale' => setting('site.default_locale'),
            'locales' => $locales->map(fn ($l, $code) => ['code' => $code, 'name' => $l['name'], 'dir' => $l['dir']])->values(),
            'registration_open' => (bool) setting('registration.open'),
            'support' => [
                'email' => setting('site.support_email'),
                'phone' => setting('site.support_phone'),
            ],
            'currency' => 'DZD',
            'timezone' => config('taalim.default_timezone'),
            'mobile' => config('taalim.mobile'),
            // Lets old app versions hide features the server doesn't offer yet (or any more).
            'features' => [
                'online_payment' => app(PaymentGateway::class)->isOnline(),
                'live_classes' => true,
                'messages' => true,
                'push' => false,
            ],
            'realtime' => config('taalim.realtime'),
            // Cloudflare Turnstile site key for the sign-up and forgotten-password forms; null = no bot check.
            'turnstile_site_key' => app(Turnstile::class)->siteKey(),
        ])->header('Cache-Control', 'public, max-age=300');
    }
}

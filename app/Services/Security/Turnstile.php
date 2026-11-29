<?php

namespace App\Services\Security;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Cloudflare Turnstile (decision 61): the app shows the widget on sign-up and forgotten
 * password and sends its token as `turnstile_token`; the server checks it with Cloudflare.
 * Off until TURNSTILE_SITE_KEY and TURNSTILE_SECRET_KEY are set.
 */
class Turnstile
{
    public function enabled(): bool
    {
        return filled(config('services.turnstile.site_key')) && filled(config('services.turnstile.secret_key'));
    }

    public function siteKey(): ?string
    {
        return $this->enabled() ? config('services.turnstile.site_key') : null;
    }

    /** @throws ValidationException when the token is missing or Cloudflare refuses it */
    public function verify(Request $request, string $action): void
    {
        if (! $this->enabled()) {
            return;
        }

        $token = (string) $request->input('turnstile_token', '');
        $passed = false;
        if ($token !== '' && strlen($token) <= 2048) {
            $response = rescue(fn () => Http::asForm()->timeout(8)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => config('services.turnstile.secret_key'),
                'response' => $token,
                'remoteip' => $request->ip(),
            ]), report: true);
            // If Cloudflare can't be reached, let people through rather than lock out sign-ups.
            $passed = $response === null || $response->failed()
                || ($response->json('success') === true && in_array($response->json('action'), [null, '', $action], true));
        }

        if (! $passed) {
            throw ValidationException::withMessages(['turnstile_token' => __('Please confirm you are not a robot, then try again.')]);
        }
    }
}

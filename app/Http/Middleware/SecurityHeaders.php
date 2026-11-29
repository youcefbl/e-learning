<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /** Origins of the private and public buckets, worked out once per worker. */
    protected static ?array $storageOrigins = null;

    public function handle(Request $request, Closure $next): Response
    {
        $csp = $this->cspMode($request);
        if ($csp !== 'off') {
            Vite::useCspNonce();
        }

        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        if (! $response->headers->has('X-Frame-Options')) {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        }
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        if ($csp !== 'off') {
            $response->headers->set($csp === 'enforce' ? 'Content-Security-Policy' : 'Content-Security-Policy-Report-Only', $this->policy());
        }

        return $response;
    }

    /**
     * Security plan S4: a content security policy for the student app (/app), where lesson text
     * written by teachers is shown. "report" only logs what would be blocked (POST /csp-report).
     * Off while Vite's dev server runs (its scripts come from another origin).
     */
    protected function cspMode(Request $request): string
    {
        $mode = (string) config('taalim.csp_mode', 'off');

        return in_array($mode, ['report', 'enforce'], true) && ($request->is('app') || $request->is('app/*')) && ! Vite::isRunningHot()
            ? $mode
            : 'off';
    }

    protected function policy(): string
    {
        $storage = implode(' ', $this->storageOrigins());
        $realtime = config('taalim.realtime');
        $ws = ($realtime['scheme'] === 'https' ? 'wss' : 'ws').'://'.$realtime['host'].(in_array((int) $realtime['port'], [80, 443], true) ? '' : ':'.$realtime['port']);
        $turnstile = 'https://challenges.cloudflare.com';

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-".Vite::cspNonce()."' {$turnstile}",
            // React and Radix set style attributes.
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob: {$storage}",
            "media-src 'self' blob: {$storage}",
            "connect-src 'self' {$storage} {$ws} {$turnstile}",
            "frame-src {$turnstile}",
            "font-src 'self' data:",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            'report-uri '.url('/csp-report'),
        ]);
    }

    /** @return list<string> */
    protected function storageOrigins(): array
    {
        return static::$storageOrigins ??= collect([
            rescue(fn () => Storage::disk('media')->temporaryUrl('csp', now()->addMinute()), report: false),
            config('filesystems.disks.media.endpoint'),
            config('filesystems.disks.media.temporary_url'),
            config('filesystems.disks.public_media.url'),
        ])->filter()->map(function (string $url) {
            $parts = parse_url($url);

            return isset($parts['scheme'], $parts['host']) ? $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '') : null;
        })->filter()->unique()->values()->all();
    }
}

<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiError;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/** Disabled accounts are signed out everywhere on their next request. Also records last_seen_at. */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->is_active) {
            $token = $user->currentAccessToken();
            if ($token instanceof PersonalAccessToken) {
                $token->delete();
            } elseif ($request->hasSession()) {
                auth('web')->logout();
                $request->session()->invalidate();
            }

            throw new ApiError('account_disabled', __('This account is disabled. Contact the school.'), 403);
        }

        // Raw value: a freshly created model may not have the column loaded yet.
        $seen = $user?->getRawOriginal('last_seen_at');
        if ($user && (! $seen || now()->subMinutes(5)->gt($seen))) {
            $user->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}

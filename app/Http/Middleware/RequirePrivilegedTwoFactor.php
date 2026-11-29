<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiError;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Back-office users (admin, office staff) must set up two-step verification before using the API
 * or real-time channels, when `taalim.require_back_office_2fa` is on (production). The panel has
 * the same rule (AdminPanelProvider). Until it's set up they can only sign in, read their
 * account, and set up two-step verification, so a session issued before the rule was switched
 * on is limited the same way.
 */
class RequirePrivilegedTwoFactor
{
    /** Routes an account without two-step verification still needs to set it up. */
    public const ALLOWED = [
        'api.v1.app-config',
        'api.v1.plans',
        'api.v1.catalog.*',
        'api.v1.auth.*',
        'api.v1.me',
        'api.v1.me.two-factor.*',
        'api.v1.me.password',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('taalim.require_back_office_2fa') || $request->routeIs(...self::ALLOWED)) {
            return $next($request);
        }

        $user = $request->user('sanctum');
        if ($user instanceof User && $user->two_factor_confirmed_at === null && $user->hasAnyRole((array) config('taalim.admin_panel_roles'))) {
            throw new ApiError('two_factor_setup_required', __('Set up two-step verification in your account before using the school tools.'), 403);
        }

        return $next($request);
    }
}

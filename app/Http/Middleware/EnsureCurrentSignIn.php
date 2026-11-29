<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiError;
use App\Services\Auth\SignIns;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The request's sign-in must still be current: a student who signed in on another device,
 * or was signed out from the Account page or by the office, is stopped here (decision 59).
 */
class EnsureCurrentSignIn
{
    public function __construct(protected SignIns $signIns) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ($reason = $this->signIns->verify($request, $user))) {
            if (! $request->is('api/*')) {
                return redirect()->guest(Filament::getLoginUrl());
            }
            ['code' => $code, 'message' => $message] = $this->signIns->signedOutError($reason);

            throw new ApiError($code, $message, 401);
        }

        return $next($request);
    }
}

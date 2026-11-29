<?php

use App\Exceptions\ApiErrorRenderer;
use App\Http\Middleware\EnsureCurrentSignIn;
use App\Http\Middleware\EnsureEmailVerified;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RequirePrivilegedTwoFactor;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Channel auth at /api/v1/broadcasting/auth works with the cookie and with tokens. Disabled
    // accounts are refused like on every API route; chat channels also need a confirmed email
    // (routes/channels.php), like the chat endpoints.
    // Back-office accounts need two-step verification set up first (production), here and on the API.
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['prefix' => 'api/v1', 'middleware' => ['api', 'auth:sanctum', 'active', 'signed-in', RequirePrivilegedTwoFactor::class]])
    ->withMiddleware(function (Middleware $middleware): void {
        // Requests from the website (SANCTUM_STATEFUL_DOMAINS) use the session cookie;
        // the apps send a bearer token.
        $middleware->statefulApi();
        // Trusted proxies come from TRUSTED_PROXIES (AppServiceProvider): trusting every address
        // let any client fake X-Forwarded-For and get around the per-IP sign-in limit.
        $middleware->append(SecurityHeaders::class);
        $middleware->web(append: [SetLocale::class]);
        $middleware->api(append: [SetLocale::class, RequirePrivilegedTwoFactor::class]);
        $middleware->throttleApi();
        // Language first, so errors from auth and throttling are translated too.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, SetLocale::class);
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'signed-in' => EnsureCurrentSignIn::class,
            'verified.api' => EnsureEmailVerified::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(new ApiErrorRenderer);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

<?php

namespace App\Exceptions;

use App\Services\Auth\SignIns;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Every API error has the same shape:
 * {"error": {"code": "validation_failed", "message": "...", "fields": {"email": ["..."]}}}
 */
class ApiErrorRenderer
{
    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        [$status, $code, $message, $extra] = match (true) {
            $e instanceof ApiError => [$e->getStatusCode(), $e->errorCode, $e->getMessage(), $e->extra],
            $e instanceof ValidationException => [422, 'validation_failed', __('Some fields are not valid.'), ['fields' => $e->errors()]],
            $e instanceof AuthenticationException => $this->unauthenticated($request),
            $e instanceof AuthorizationException, $e instanceof AccessDeniedHttpException => [403, 'forbidden', __('You are not allowed to do this.'), []],
            $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => [404, 'not_found', __('Not found.'), []],
            $e instanceof ThrottleRequestsException => [429, 'too_many_requests', __('Too many attempts. Try again in a moment.'), [
                'retry_after' => (int) ($e->getHeaders()['Retry-After'] ?? 60),
            ]],
            $e instanceof TokenMismatchException => [419, 'session_expired', __('Your session expired. Reload and try again.'), []],
            $e instanceof HttpExceptionInterface => [$e->getStatusCode(), 'http_'.$e->getStatusCode(), $e->getMessage() ?: __('Request failed.'), []],
            default => [500, 'server_error', config('app.debug') ? $e->getMessage() : __('Something went wrong. Please try again.'), []],
        };

        $headers = ($e instanceof HttpExceptionInterface ? $e->getHeaders() : []) + ['Content-Language' => app()->getLocale()];

        return response()->json(['error' => ['code' => $code, 'message' => $message] + $extra], $status, $headers);
    }

    /** An app whose token was ended (signed in elsewhere, signed out remotely) is told why. */
    protected function unauthenticated(Request $request): array
    {
        $reason = app(SignIns::class)->endedTokenReason($request->bearerToken());
        if ($reason) {
            ['code' => $code, 'message' => $message] = app(SignIns::class)->signedOutError($reason);

            return [401, $code, $message, []];
        }

        return [401, 'unauthenticated', __('Please sign in.'), []];
    }
}

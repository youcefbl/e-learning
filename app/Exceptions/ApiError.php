<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** An error the API returns as {error: {code, message}} with a stable code the apps can switch on. */
class ApiError extends HttpException
{
    public function __construct(public readonly string $errorCode, string $message, int $status = 400, public readonly array $extra = [])
    {
        parent::__construct($status, $message);
    }
}

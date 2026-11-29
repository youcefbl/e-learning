<?php

namespace App\Services\Live;

use Illuminate\Http\Client\Response;
use RuntimeException;

class MeetingProviderException extends RuntimeException
{
    /** Temporary problems (rate limit, 5xx, network) are retried; others are not. */
    public function __construct(string $message, public readonly bool $retryable = false, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function fromResponse(string $provider, Response $response): self
    {
        $body = $response->json();
        $detail = $body['message'] ?? $body['error']['message'] ?? $body['error_description'] ?? $body['error'] ?? mb_substr($response->body(), 0, 200);

        return new self(sprintf('%s: HTTP %d — %s', $provider, $response->status(), is_string($detail) ? $detail : json_encode($detail)),
            retryable: $response->status() === 429 || $response->serverError());
    }
}

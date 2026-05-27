<?php

namespace App\Infrastructure\Exception\Provider;

/**
 * Thrown when the ESP returns HTTP 5xx or DNS/connection-refused at infrastructure level.
 *
 * ErrorClassifier maps this to ErrorClass::SERVER_ERROR:
 *   - maxAttempts = 5
 *   - baseDelaySeconds = 30, pure exponential backoff (no jitter)
 *   - FallbackChain: dead-letter + critical alert to on-call
 *
 * statusCode: the raw HTTP status returned by the provider (503, 502, 500 …).
 * Useful in the FallbackChain context array for on-call investigation.
 */
final class ProviderUnavailableException extends \RuntimeException
{
    public function __construct(
        private readonly int $statusCode = 503,
        string $message = 'Email provider unavailable',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }
}

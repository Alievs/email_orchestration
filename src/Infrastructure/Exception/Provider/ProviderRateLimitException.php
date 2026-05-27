<?php

namespace App\Infrastructure\Exception\Provider;

/**
 * Thrown when the ESP responds with HTTP 429 Too Many Requests.
 *
 * retryAfter — parsed from the Retry-After header (seconds), null if absent.
 * RetryPolicy::delaySeconds() uses this value directly when present,
 * so the provider implementation MUST populate it whenever the header exists.
 */
final class ProviderRateLimitException extends \RuntimeException
{
    public function __construct(
        private readonly ?int $retryAfter = null,
        string $message = 'Provider rate limit exceeded',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 429, $previous);
    }

    /** Seconds to wait, as specified by the provider. null = no header present. */
    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }
}

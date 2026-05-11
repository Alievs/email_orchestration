<?php

namespace App\Domain\Policy;

use App\Domain\Enum\ErrorClass;
use App\Domain\Service\ErrorClassifier;
use App\Infrastructure\Exception\Provider\ProviderRateLimitException;

final class RetryPolicy
{
    public function __construct(
        private readonly ErrorClassifier $classifier,
    ) {}

    /**
     * Returns true if the message should be retried.
     * Both conditions must hold:
     *   1. Error class is retryable by nature
     *   2. Attempt count has not exceeded the class limit
     */
    public function shouldRetry(\Throwable $e, int $attempt): bool
    {
        $class = $this->classifier->classify($e);

        return $class->isRetryable()
            && $attempt < $class->maxAttempts();
    }

    /**
     * Calculates delay in seconds before next attempt.
     *
     * THROTTLE: respects Retry-After from provider if present,
     *   falls back to exponential backoff otherwise.
     *
     * TIMEOUT: exponential backoff + random jitter
     *   to desynchronize workers that failed at the same time
     *   and prevent thundering herd on recovery.
     *
     * SERVER_ERROR: pure exponential backoff, no jitter needed
     *   since 5xx failures are not correlated across workers.
     *
     * Max cap: 7200s (2h) — prevents infinite backoff growth.
     */
    public function delaySeconds(\Throwable $e, int $attempt): int
    {
        $class = $this->classifier->classify($e);

        if (!$class->isRetryable()) {
            throw new \LogicException(
                sprintf('delaySeconds() called for non-retryable class "%s"', $class->value)
            );
        }

        if ($class === ErrorClass::THROTTLE
            && $e instanceof ProviderRateLimitException
            && $e->getRetryAfter() !== null
        ) {
            return $e->getRetryAfter();
        }

        $base = $class->baseDelaySeconds();
        $exp  = (int) min($base * (2 ** ($attempt - 1)), 7200);

        $jitter = $class === ErrorClass::TIMEOUT
            ? random_int(0, (int) ($exp * 0.3))
            : 0;

        return $exp + $jitter;
    }
}

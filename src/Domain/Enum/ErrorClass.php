<?php

namespace App\Domain\Enum;

enum ErrorClass: string
{
    case TIMEOUT      = 'timeout';
    case THROTTLE     = 'throttle';
    case SERVER_ERROR = 'server_error';
    case BAD_DATA     = 'bad_data';
    case TERMINAL     = 'terminal';

    /**
     * Retryable errors are transient — the same message
     * may succeed on a later attempt.
     * Non-retryable errors are permanent — retrying is
     * either pointless (BAD_DATA) or harmful (TERMINAL).
     */
    public function isRetryable(): bool
    {
        return match($this) {
            self::TIMEOUT,
            self::THROTTLE,
            self::SERVER_ERROR => true,
            self::BAD_DATA,
            self::TERMINAL     => false,
        };
    }

    /**
     * Maximum number of attempts before routing to FallbackChain.
     * THROTTLE gets more attempts because Retry-After
     * headers can push retries far apart.
     */
    public function maxAttempts(): int
    {
        return match($this) {
            self::TIMEOUT      => 3,
            self::THROTTLE     => 8,
            self::SERVER_ERROR => 5,
            self::BAD_DATA,
            self::TERMINAL     => 0,
        };
    }

    /**
     * Base delay in seconds before exponential backoff is applied.
     * TIMEOUT is short: network usually recovers quickly.
     * THROTTLE is long: provider explicitly asks us to wait.
     */
    public function baseDelaySeconds(): int
    {
        return match($this) {
            self::TIMEOUT      => 10,
            self::THROTTLE     => 60,
            self::SERVER_ERROR => 30,
            self::BAD_DATA,
            self::TERMINAL     => 0,
        };
    }
}

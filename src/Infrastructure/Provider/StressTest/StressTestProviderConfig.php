<?php

namespace App\Infrastructure\Provider\StressTest;

use Redis;

/**
 * Immutable configuration for StressTestPrimaryEmailProvider
 * and StressTestSecondaryEmailProvider.
 *
 * All *Rate fields are probabilities in [0.0, 1.0].
 * Their sum must not exceed 1.0 — the remainder is the success probability.
 *
 * Pre-built profiles cover the most common stress scenarios:
 *
 *   happyPath()     — 100 % success, minimal latency. Baseline / warmup run.
 *   lightChaos()    — realistic production-like error mix (~11 % total failures).
 *   heavyChaos()    — degraded-provider simulation (~38 % failures).
 *   throttleStorm() — provider aggressively rate-limiting (~52 % throttle).
 *   terminalHeavy() — high bounce/bad-data rate, tests FallbackChain TERMINAL path.
 *
 * Example — override for a custom scenario:
 *
 *   $config = new StressTestProviderConfig(
 *       timeoutRate:     0.10,
 *       throttleRate:    0.00,
 *       serverErrorRate: 0.05,
 *   );
 */
final class StressTestProviderConfig
{
    public function __construct(
        /** Fraction of calls → ProviderTimeoutException (TIMEOUT) */
        public readonly float $timeoutRate       = 0.05,
        /** Fraction of calls → ProviderRateLimitException (THROTTLE) */
        public readonly float $throttleRate      = 0.03,
        /** Fraction of calls → ProviderUnavailableException (SERVER_ERROR) */
        public readonly float $serverErrorRate   = 0.02,
        /** Fraction of calls → HardBounceException (TERMINAL) */
        public readonly float $hardBounceRate    = 0.01,
        /** Fraction of calls → InvalidEmailAddressException (BAD_DATA) */
        public readonly float $badDataRate       = 0.005,
        /** Retry-After seconds range returned with throttle responses */
        public readonly int   $retryAfterMin     = 30,
        public readonly int   $retryAfterMax     = 120,
        /** Simulated per-call latency range (microseconds via usleep) */
        public int   $latencyMinMs      = 20,
        public int   $latencyMaxMs      = 200,
    ) {
        $total = $timeoutRate + $throttleRate + $serverErrorRate
               + $hardBounceRate + $badDataRate;

        if ($total > 1.0) {
            throw new \InvalidArgumentException(
                sprintf(
                    'Sum of all failure rates cannot exceed 1.0, got %.4f',
                    $total,
                )
            );
        }
    }

    // ── Pre-built profiles ────────────────────────────────────────────────────

    /** 100 % success. Use as baseline / warmup. */
    public static function happyPath(): self
    {
        return new self(
            timeoutRate:     0.0,
            throttleRate:    0.0,
            serverErrorRate: 0.0,
            hardBounceRate:  0.0,
            badDataRate:     0.0,
            latencyMinMs:    5,
            latencyMaxMs:    30,
        );
    }

    /** Realistic production-like mix (~11 % total failure rate). */
    public static function lightChaos(): self
    {
        return new self(
            timeoutRate:     0.05,
            throttleRate:    0.03,
            serverErrorRate: 0.02,
            hardBounceRate:  0.01,
            badDataRate:     0.005,
        );
    }

    /** Severely degraded provider (~38 % failure rate). */
    public static function heavyChaos(): self
    {
        return new self(
            timeoutRate:     0.15,
            throttleRate:    0.10,
            serverErrorRate: 0.08,
            hardBounceRate:  0.03,
            badDataRate:     0.02,
            latencyMinMs:    100,
            latencyMaxMs:    800,
        );
    }

    /** Provider aggressively rate-limiting. Tests THROTTLE retry budget. */
    public static function throttleStorm(): self
    {
        return new self(
            timeoutRate:     0.02,
            throttleRate:    0.50,
            serverErrorRate: 0.01,
            hardBounceRate:  0.0,
            badDataRate:     0.0,
            retryAfterMin:   60,
            retryAfterMax:   300,
        );
    }

    /** High bounce / bad-data rate. Tests TERMINAL + BAD_DATA paths heavily. */
    public static function terminalHeavy(): self
    {
        return new self(
            timeoutRate:     0.02,
            throttleRate:    0.01,
            serverErrorRate: 0.01,
            hardBounceRate:  0.15,
            badDataRate:     0.08,
        );
    }

    public static function fromRedis(Redis $redis): self
    {
        $profile = $redis->get('stress_test_profile') ?: 'lightChaos';

        return match ($profile) {
            'happyPath'     => self::happyPath(),
            'heavyChaos'    => self::heavyChaos(),
            'throttleStorm' => self::throttleStorm(),
            'terminalHeavy' => self::terminalHeavy(),
            default         => self::lightChaos(),
        };
    }
}

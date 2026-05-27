<?php

namespace App\Infrastructure\Provider\StressTest;

use App\Domain\Port\SendEmailRequest;
use App\Infrastructure\Exception\Provider\ProviderTimeoutException;
use App\Infrastructure\Exception\Provider\ProviderUnavailableException;
use App\Infrastructure\Provider\SecondaryEmailProvider;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Stress-test implementation of the secondary (fallback) EmailProvider.
 *
 * Intentionally more reliable than the primary — the secondary is used
 * by FallbackChain::trySecondaryProvider() only after ErrorClass::TIMEOUT
 * exhausts all primary retries. If the secondary also fails, FallbackChain
 * publishes to dead-letter and fires a critical alert.
 *
 * Differences from primary:
 *  - No THROTTLE: secondary providers typically don't share rate-limit
 *    quotas with the primary.
 *  - No TERMINAL/BAD_DATA: FallbackChain does not call the secondary
 *    for those error classes; we mirror that semantics here.
 *  - Lower default failure rates: represents a more stable backup provider.
 *  - Returns void: FallbackChain does not collect a providerMessageId
 *    from the secondary (no sent-log row to update).
 *
 * Usage:
 *   $secondary = new StressTestSecondaryEmailProvider(
 *       new StressTestProviderConfig(timeoutRate: 0.02, serverErrorRate: 0.01),
 *   );
 */
final class StressTestSecondaryEmailProvider implements SecondaryEmailProvider
{
    /** @var array<string, int> */
    private array $stats = [
        'success'      => 0,
        'timeout'      => 0,
        'server_error' => 0,
    ];

    public function __construct(
        private readonly StressTestProviderConfig $config = new StressTestProviderConfig(
            timeoutRate:     0.02,   // much more reliable than primary defaults
            throttleRate:    0.00,
            serverErrorRate: 0.01,
            hardBounceRate:  0.00,
            badDataRate:     0.00,
            latencyMinMs:    50,
            latencyMaxMs:    400,    // slightly higher latency than primary — CDN distance
        ),
        private readonly LoggerInterface          $logger = new NullLogger(),
    ) {}

    /**
     * FallbackChain currently passes the raw Messenger message object.
     * Once FallbackChain is refactored to pass SendEmailRequest,
     * the parameter type can be narrowed.
     */
    public function send(SendEmailRequest $request): void
    {
        $this->simulateLatency();
        $this->throwIfFailed();

        $this->stats['success']++;

        $this->logger->info('stress.secondary.sent', [
            'contact_id'        => $request->contactId,
            'sequence_email_id' => $request->sequenceEmailId,
        ]);
    }

    // ── Internal ──────────────────────────────────────────────────────────────

    /**
     * Secondary provider only simulates TIMEOUT and SERVER_ERROR.
     * TERMINAL / BAD_DATA are data problems that won't change between providers.
     * THROTTLE is intentionally excluded (separate quota).
     */
    private function throwIfFailed(): void
    {
        $roll = $this->roll();
        $c    = $this->config;

        $cumulative = 0.0;

        $cumulative += $c->timeoutRate;
        if ($roll < $cumulative) {
            $this->stats['timeout']++;
            throw new ProviderTimeoutException('Simulated secondary provider timeout');
        }

        $cumulative += $c->serverErrorRate;
        if ($roll < $cumulative) {
            $this->stats['server_error']++;
            throw new ProviderUnavailableException(
                503,
                'Simulated secondary provider unavailable',
            );
        }
    }

    private function simulateLatency(): void
    {
        if ($this->config->latencyMaxMs <= 0) {
            return;
        }

        $ms = random_int($this->config->latencyMinMs, $this->config->latencyMaxMs);
        usleep($ms * 1_000);
    }

    private function roll(): float
    {
        return random_int(0, 999_999) / 1_000_000.0;
    }

    // ── Observability ─────────────────────────────────────────────────────────

    public function getStats(): array
    {
        return $this->stats;
    }

    public function resetStats(): void
    {
        $this->stats = array_fill_keys(array_keys($this->stats), 0);
    }
}

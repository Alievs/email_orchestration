<?php

namespace App\Infrastructure\Provider\StressTest;

use App\Domain\Exception\Sequence\HardBounceException;
use App\Domain\Exception\Sequence\InvalidEmailAddressException;
use App\Domain\Port\EmailProvider;
use App\Domain\Port\SendEmailRequest;
use App\Infrastructure\Exception\Provider\ProviderRateLimitException;
use App\Infrastructure\Exception\Provider\ProviderTimeoutException;
use App\Infrastructure\Exception\Provider\ProviderUnavailableException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Stress-test implementation of the primary EmailProvider.
 *
 * Simulates the full exception taxonomy that ErrorClassifier + RetryMiddleware
 * + FallbackChain are designed to handle, with configurable probabilities.
 *
 * Typical usage in a stress run:
 *
 *   $provider = new StressTestPrimaryEmailProvider(
 *       StressTestProviderConfig::heavyChaos(),
 *   );
 *
 *   // ... run scenario via message bus ...
 *
 *   $stats = $provider->getStats();
 *   // assert ratios, dead-letter counts, etc.
 *   $provider->resetStats();
 *
 * Thread safety:
 *   Each Symfony worker process has its own provider instance, so $stats
 *   are per-process. Aggregate across processes via shared Redis counters
 *   or collect from logs.
 */
final class StressTestPrimaryEmailProvider implements EmailProvider
{
    /** @var array<string, int> */
    private array $stats = [
        'success'      => 0,
        'timeout'      => 0,
        'throttle'     => 0,
        'server_error' => 0,
        'hard_bounce'  => 0,
        'bad_data'     => 0,
    ];
    private array $latencyMs = [];
    public function __construct(
        private readonly StressTestProviderConfig $config = new StressTestProviderConfig(),
        private readonly LoggerInterface          $logger = new NullLogger(),
    ) {}

    public function send(SendEmailRequest $request): string
    {
        $this->simulateLatency();
        $this->throwIfFailed($request);

        $id = $this->generateMessageId('primary', $request);
        $this->stats['success']++;

        $this->logger->debug('stress.primary.sent', [
            'provider_message_id' => $id,
            'contact_id'          => $request->contactId,
            'sequence_email_id'   => $request->sequenceEmailId,
        ]);

        return $id;
    }

    // ── Internal ──────────────────────────────────────────────────────────────

    /**
     * Rolls the dice once per call and throws the matching exception,
     * or returns without throwing (success path).
     *
     * Order matters: TERMINAL/BAD_DATA are checked first so they are never
     * accidentally retried (mirrors ErrorClassifier priority).
     */
    private function throwIfFailed(SendEmailRequest $request): void
    {
        $roll = $this->roll();
        $c    = $this->config;

        $scenarios = [
            // ErrorClass::TERMINAL — checked first, per compliance requirements
            $c->hardBounceRate  => function () use ($request): never {
                $this->stats['hard_bounce']++;
                throw new HardBounceException(
                    sprintf('Simulated hard bounce: %s', $request->toEmail)
                );
            },
            // ErrorClass::BAD_DATA
            $c->badDataRate     => function () use ($request): never {
                $this->stats['bad_data']++;
                throw new InvalidEmailAddressException(
                    sprintf('Simulated bad email address: %s', $request->toEmail)
                );
            },
            // ErrorClass::THROTTLE
            $c->throttleRate    => function (): never {
                $this->stats['throttle']++;
                $retryAfter = random_int(
                    $this->config->retryAfterMin,
                    $this->config->retryAfterMax,
                );
                throw new ProviderRateLimitException(
                    retryAfter: $retryAfter,
                    message:    sprintf(
                        'Simulated rate limit. Retry-After: %ds',
                        $retryAfter,
                    ),
                );
            },
            // ErrorClass::TIMEOUT
            $c->timeoutRate     => function (): never {
                $this->stats['timeout']++;
                throw new ProviderTimeoutException('Simulated connection timeout');
            },
            // ErrorClass::SERVER_ERROR
            $c->serverErrorRate => function (): never {
                $this->stats['server_error']++;
                $status = [500, 502, 503][random_int(0, 2)];
                throw new ProviderUnavailableException(
                    statusCode: $status,
                    message:    sprintf('Simulated provider error HTTP %d', $status),
                );
            },
        ];

        $cumulative = 0.0;
        foreach ($scenarios as $rate => $thrower) {
            $cumulative += (float) $rate;
            if ($roll < $cumulative) {
                $thrower();
            }
        }
        // $roll >= cumulative → success
    }

    private function simulateLatency(): void
    {
        if ($this->config->latencyMaxMs <= 0) {
            return;
        }

        $ms = random_int($this->config->latencyMinMs, $this->config->latencyMaxMs);
        $this->latencyMs[] = $ms;
        usleep($ms * 1_000);
    }

    /** Uniform random float in [0.0, 1.0). */
    private function roll(): float
    {
        return random_int(0, 999_999) / 1_000_000.0;
    }

    private function generateMessageId(string $provider, SendEmailRequest $request): string
    {
        return sprintf(
            'stress-%s-%s-c%d-e%d',
            $provider,
            bin2hex(random_bytes(8)),
            $request->contactId,
            $request->sequenceEmailId,
        );
    }

    // ── Observability ─────────────────────────────────────────────────────────

    /**
     * Snapshot of per-outcome counters since last resetStats().
     *
     * Keys: success | timeout | throttle | server_error | hard_bounce | bad_data
     */
    public function getStats(): array
    {
        $total = $this->getTotalCalls();

        return array_merge($this->stats, [
            'total'        => $total,
            'success_rate' => $total > 0 ? round($this->stats['success'] / $total, 4) : 0.0,
            'failure_rate' => $this->getObservedFailureRate(),
            'latency_p50'  => $this->getLatencyPercentile(50),
            'latency_p95'  => $this->getLatencyPercentile(95),
            'latency_p99'  => $this->getLatencyPercentile(99),
        ]);
    }

    /** Total calls processed (success + all errors). */
    public function getTotalCalls(): int
    {
        return array_sum($this->stats);
    }

    /**
     * Observed failure rate as a float in [0.0, 1.0].
     * Useful for asserting the mock behaved within expected bounds.
     */
    public function getObservedFailureRate(): float
    {
        $total = $this->getTotalCalls();

        if ($total === 0) {
            return 0.0;
        }

        $failures = $total - $this->stats['success'];

        return $failures / $total;
    }

    public function getLatencyPercentile(float $p): float
    {
        if (empty($this->latencyMs)) {
            return 0.0;
        }

        $sorted = $this->latencyMs;
        sort($sorted);
        $index = (int) ceil($p / 100.0 * count($sorted)) - 1;

        return (float) $sorted[max(0, $index)];
    }

    public function resetStats(): void
    {
        $this->stats = array_fill_keys(array_keys($this->stats), 0);
        $this->latencyMs = [];
    }
}

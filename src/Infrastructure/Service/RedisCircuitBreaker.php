<?php

namespace App\Infrastructure\Service;

use Psr\Log\LoggerInterface;

/**
 * Redis-backed circuit breaker per provider.
 *
 * open()  → sets key with TTL (auto-closes after probe interval)
 * close() → deletes key immediately
 * isOpen()→ checks key existence
 *
 * TTL acts as automatic half-open probe:
 * after $probeTtlSeconds the breaker closes itself
 * and the next request tests if provider recovered.
 */
final class RedisCircuitBreaker implements CircuitBreaker
{
    /**
     * How long the breaker stays open before auto-closing
     * to probe if provider recovered. Default: 5 minutes.
     */
    private const int DEFAULT_PROBE_TTL_SECONDS = 300;

    public function __construct(
        private readonly \Redis         $redis,
        private readonly LoggerInterface $logger,
        private readonly int            $probeTtlSeconds = self::DEFAULT_PROBE_TTL_SECONDS,
    ) {}

    public function open(string $provider): void
    {
        $key = $this->key($provider);

        /**
         * NX flag: only set if not already open.
         * Prevents resetting TTL on every detection cycle
         * which would keep the breaker open indefinitely
         * during a prolonged degradation.
         */
        $alreadyOpen = $this->redis->exists($key);

        $this->redis->set(
            $key,
            new \DateTimeImmutable()->format(\DateTimeImmutable::ATOM),
            ['EX' => $this->probeTtlSeconds, 'NX' => true]
        );

        if (!$alreadyOpen) {
            $this->logger->warning('circuit_breaker.opened', [
                'provider'         => $provider,
                'probe_ttl_seconds' => $this->probeTtlSeconds,
            ]);
        }
    }

    public function close(string $provider): void
    {
        $existed = (bool) $this->redis->del($this->key($provider));

        if ($existed) {
            $this->logger->info('circuit_breaker.closed', [
                'provider' => $provider,
            ]);
        }
    }

    public function isOpen(string $provider): bool
    {
        return (bool) $this->redis->exists($this->key($provider));
    }

    private function key(string $provider): string
    {
        return "circuit_breaker:{$provider}";
    }
}

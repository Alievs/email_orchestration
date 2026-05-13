<?php

namespace App\Infrastructure\Telemetry;

use Psr\Log\LoggerInterface;
use App\Infrastructure\Service\AlertService;
use App\Infrastructure\Service\CircuitBreaker;
use App\Infrastructure\Telemetry\DTO\DegradationSignal;

final class ProviderDegradationDetector
{
    /**
     * A provider is considered degraded when at least 2 of these
     * 4 signals fire simultaneously over the last 5 minutes.
     * Single signals are normal noise — two correlated signals
     * indicate a real degradation pattern.
     */
    private const THRESHOLDS = [
        'error_rate'    => 0.15,  // >15% failed of total
        'retry_rate'    => 0.25,  // >25% messages with at least 1 retry
        'p99_latency_s' => 8.0,   // p99 delivery > 8 seconds
        'throttle_rate' => 0.10,  // >10% THROTTLE errors of total
    ];

    public function __construct(
        private readonly PrometheusQueryClient $prometheus,
        private readonly CircuitBreaker        $circuitBreaker,
        private readonly AlertService          $alerts,
        private readonly LoggerInterface      $logger,
    ) {}

    /**
     * Called every minute via cron / scheduler.
     * Queries Prometheus HTTP API directly — does not
     * depend on in-process metrics to avoid coupling.
     */
    public function detect(string $provider): DegradationReport
    {
        $signals = [];

        // ── Signal 1: error rate ───────────────────────────────────
        $total  = $this->query(
            "rate(sequence_emails_total{provider='{$provider}'}[5m])"
        );
        $failed = $this->query(
            "rate(sequence_emails_total{provider='{$provider}',status='failed'}[5m])"
        );

        if ($total > 0 && ($failed / $total) > self::THRESHOLDS['error_rate']) {
            $signals[] = new DegradationSignal('error_rate', $failed / $total);
        }

        // ── Signal 2: retry rate ───────────────────────────────────
        $retries = $this->query(
            "rate(sequence_retries_total{provider='{$provider}'}[5m])"
        );

        if ($total > 0 && ($retries / $total) > self::THRESHOLDS['retry_rate']) {
            $signals[] = new DegradationSignal('retry_rate', $retries / $total);
        }

        // ── Signal 3: p99 latency ──────────────────────────────────
        $p99 = $this->query(
            "histogram_quantile(0.99,
                rate(sequence_delivery_duration_seconds_bucket{provider='{$provider}'}[5m])
            )"
        );

        if ($p99 > self::THRESHOLDS['p99_latency_s']) {
            $signals[] = new DegradationSignal('p99_latency', $p99);
        }

        // ── Signal 4: throttle burst ───────────────────────────────
        $throttle = $this->query(
            "rate(sequence_retries_total{provider='{$provider}',error_class='throttle'}[5m])"
        );

        if ($total > 0 && ($throttle / $total) > self::THRESHOLDS['throttle_rate']) {
            $signals[] = new DegradationSignal('throttle_burst', $throttle / $total);
        }

        // ── Decision: 2+ signals = degraded ───────────────────────
        $isDegraded = count($signals) >= 2;

        if ($isDegraded) {
            /**
             * Open circuit breaker: new messages for this provider
             * will be routed to secondary without even attempting primary.
             * CircuitBreaker auto-closes after a probe interval.
             */
            $this->circuitBreaker->open($provider);

            $this->alerts->warning(
                "provider.{$provider}.degraded",
                [
                    'provider' => $provider,
                    'signals'  => array_map(
                        fn(DegradationSignal $s) => [
                            'name'  => $s->name,
                            'value' => $s->value,
                        ],
                        $signals
                    ),
                ]
            );

            $this->logger->warning('provider.degradation_detected', [
                'provider'     => $provider,
                'signal_count' => count($signals),
                'signals'      => array_column($signals, 'name'),
            ]);
        } elseif ($this->circuitBreaker->isOpen($provider)) {
            /**
             * Previously degraded but signals cleared.
             * Close circuit breaker — resume normal routing.
             */
            $this->circuitBreaker->close($provider);

            $this->logger->info('provider.degradation_resolved', [
                'provider' => $provider,
            ]);
        }

        return new DegradationReport($provider, $signals, $isDegraded);
    }

    private function query(string $promql): float
    {
        return (float) ($this->prometheus->instantQuery($promql) ?? 0.0);
    }
}

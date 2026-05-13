<?php

namespace App\Infrastructure\Telemetry;

use App\Domain\Enum\ErrorClass;
use Prometheus\CollectorRegistry;
use Prometheus\Exception\MetricsRegistrationException;

final class SequenceMetricsCollector
{
    /**
     * @throws MetricsRegistrationException
     */
    public function __construct(
        private readonly CollectorRegistry $registry,
    ) {
        $this->initializeMetrics();
    }

    /**
     * @throws MetricsRegistrationException
     */
    private function initializeMetrics(): void
    {
        // ── Queue lag ──────────────────────────────────────────────
        $this->registry->getOrRegisterGauge(
            namespace:   'sequence',
            name:        'queue_lag_seconds',
            help:        'Seconds between scheduled_at and actual processing',
            labels:      ['queue']
        );

        // ── Delivery ───────────────────────────────────────────────
        $this->registry->getOrRegisterCounter(
            namespace:   'sequence',
            name:        'emails_total',
            help:        'Emails attempted by provider and status',
            labels:      ['provider', 'status'] // status: sent|failed|skipped
        );

        $this->registry->getOrRegisterHistogram(
            namespace:   'sequence',
            name:        'delivery_duration_seconds',
            help:        'Provider API call duration in seconds',
            labels:      ['provider'],
            buckets:     [.05, .1, .25, .5, 1, 2.5, 5, 10]
        );

        // ── Orchestration path (canary) ────────────────────────
        $this->registry->getOrRegisterCounter(
            namespace:   'sequence',
            name:        'orchestration_path_total',
            help:        'Orchestration path taken per message',
            labels:      ['path', 'status'] // path: new|legacy, status: success|error
        );

        $this->registry->getOrRegisterHistogram(
            namespace:   'sequence',
            name:        'orchestration_duration_seconds',
            help:        'Orchestration handler duration',
            labels:      ['path'],
            buckets:     [.01, .05, .1, .25, .5, 1, 2.5, 5]
        );

        // ── Retry / dead-letter ────────────────────────────────────
        $this->registry->getOrRegisterCounter(
            namespace:   'sequence',
            name:        'retries_total',
            help:        'Retry attempts by provider and error class',
            labels:      ['provider', 'error_class']
        );

        $this->registry->getOrRegisterCounter(
            namespace:   'sequence',
            name:        'dead_letters_total',
            help:        'Messages routed to dead-letter exchange',
            labels:      ['provider', 'error_class']
        );

        // ── Callbacks ──────────────────────────────────────────────
        $this->registry->getOrRegisterCounter(
            namespace:   'sequence',
            name:        'callbacks_total',
            help:        'Webhook callbacks received by provider and type',
            labels:      ['provider', 'type'] // type: open|click|bounce_soft|bounce_hard
        );

        $this->registry->getOrRegisterCounter(
            namespace:   'sequence',
            name:        'callback_duplicates_total',
            help:        'Duplicate callbacks blocked by idempotency check',
            labels:      ['provider', 'type']
        );

        // ── Shadow mode divergence  ────────────────────────────
        $this->registry->getOrRegisterCounter(
            namespace:   'sequence',
            name:        'shadow_divergence_total',
            help:        'Shadow mode result mismatches between new and legacy path',
            labels:      ['sequence_id']
        );

        $this->registry->getOrRegisterCounter(
            namespace:   'sequence',
            name:        'shadow_match_total',
            help:        'Shadow mode result matches between new and legacy path',
            labels:      ['sequence_id']
        );
    }

    // ── Queue ──────────────────────────────────────────────────────

    /**
     * @throws MetricsRegistrationException
     */
    public function recordQueueLag(string $queue, float $lagSeconds): void
    {
        $this->registry
            ->getOrRegisterGauge('sequence', 'queue_lag_seconds', '', ['queue'])
            ->set($lagSeconds, ['queue' => $queue]);
    }

    // ── Delivery ───────────────────────────────────────────────────

    public function recordDelivery(
        string $provider,
        string $status,
        float $durationSeconds
    ): void {
        $this->registry
            ->getOrRegisterCounter('sequence', 'emails_total', '', ['provider', 'status'])
            ->inc(['provider' => $provider, 'status' => $status]);

        $this->registry
            ->getOrRegisterHistogram('sequence', 'delivery_duration_seconds', '',
                ['provider'], [.05, .1, .25, .5, 1, 2.5, 5, 10]
            )
            ->observe($durationSeconds, ['provider' => $provider]);
    }

    // ── Orchestration ──────────────────────────────────────────────

    public function recordOrchestrationPath(
        string $path,
        string $status,
        float $durationSeconds
    ): void {
        $this->registry
            ->getOrRegisterCounter('sequence', 'orchestration_path_total', '', ['path', 'status'])
            ->inc(['path' => $path, 'status' => $status]);

        $this->registry
            ->getOrRegisterHistogram('sequence', 'orchestration_duration_seconds', '', ['path'], [])
            ->observe($durationSeconds, ['path' => $path]);
    }

    // ── Retry / dead-letter ────────────────────────────────────────

    public function recordRetry(string $provider, ErrorClass $class): void
    {
        $this->registry
            ->getOrRegisterCounter('sequence', 'retries_total', '', ['provider', 'error_class'])
            ->inc(['provider' => $provider, 'error_class' => $class->value]);
    }

    public function recordDeadLetter(string $provider, ErrorClass $class): void
    {
        $this->registry
            ->getOrRegisterCounter('sequence', 'dead_letters_total', '', ['provider', 'error_class'])
            ->inc(['provider' => $provider, 'error_class' => $class->value]);
    }

    // ── Callbacks ──────────────────────────────────────────────────

    public function recordCallback(
        string $provider,
        string $type,
        bool $duplicate = false
    ): void {
        $metric = $duplicate
            ? 'callback_duplicates_total'
            : 'callbacks_total';

        $this->registry
            ->getOrRegisterCounter('sequence', $metric, '', ['provider', 'type'])
            ->inc(['provider' => $provider, 'type' => $type]);
    }

    // ── Shadow mode ────────────────────────────────────────────────

    public function recordShadowDivergence(int $sequenceId): void
    {
        $this->registry
            ->getOrRegisterCounter('sequence', 'shadow_divergence_total', '', ['sequence_id'])
            ->inc(['sequence_id' => (string) $sequenceId]);
    }

    public function recordShadowMatch(int $sequenceId): void
    {
        $this->registry
            ->getOrRegisterCounter('sequence', 'shadow_match_total', '', ['sequence_id'])
            ->inc(['sequence_id' => (string) $sequenceId]);
    }

    // ── Generic increment (used by ShadowModeRunner) ───────────────

    public function inc(string $metricName, array $labels = []): void
    {
        $this->registry
            ->getOrRegisterCounter('sequence', $metricName, '', array_keys($labels))
            ->inc($labels);
    }
}

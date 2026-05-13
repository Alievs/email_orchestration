<?php

namespace App\Infrastructure\Message\Middleware;

use App\Domain\Service\ErrorClassifier;
use App\Infrastructure\Message\RescheduleDeliveryMessage;
use App\Infrastructure\Message\ScheduleDeliveryMessage;
use App\Infrastructure\Message\Stamp\SendEmailRequestStamp;
use App\Infrastructure\Telemetry\SequenceMetricsCollector;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

final class TelemetryMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly SequenceMetricsCollector $metrics,
        private readonly ErrorClassifier          $classifier,
    ) {}

    /**
     * Sits OUTSIDE RetryMiddleware in the stack:
     *
     *   TelemetryMiddleware        ← outermost, sees final outcome
     *     CorrelationDispatchMiddleware
     *       RetryMiddleware
     *         actual handler
     *
     * This ordering matters: if TelemetryMiddleware were inside
     * RetryMiddleware, RecoverableException would look like success.
     */
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $start    = hrtime(true);
        // Envelope is mutated within the stack - we store a reference to the enriched version.
        // Initially matches the incoming one; updated in the try block after the stack is called.
        $enrichedEnvelope = $envelope;

        // ── Queue lag ──────────────────────────────────────────────
        $msg = $envelope->getMessage();
        if (property_exists($msg, 'scheduledAt') && $msg->scheduledAt instanceof \DateTimeImmutable) {
            $lag = time() - $msg->scheduledAt->getTimestamp();
            $this->metrics->recordQueueLag(
                $msg->queue ?? 'default',
                max(0, $lag)
            );
        }

        try {
            $enrichedEnvelope = $stack->next()->handle($envelope, $stack);

            // ── Success ────────────────────────────────────────────
            $duration = (hrtime(true) - $start) / 1e9;
            $provider = $this->resolveProvider($enrichedEnvelope);

            $this->metrics->recordDelivery($provider, 'sent', $duration);

            return $enrichedEnvelope;

        } catch (RecoverableMessageHandlingException $e) {

            // ── Retry scheduled ────────────────────────────────────
            $provider = $this->resolveProvider($enrichedEnvelope);
            $class    = $this->classifier->classify($e->getPrevious() ?? $e);

            $this->metrics->recordRetry($provider, $class);

            // Re-throw so Messenger can requeue with delay
            throw $e;

        } catch (UnrecoverableMessageHandlingException $e) {

            // ── Dead-lettered ──────────────────────────────────────
            $provider = $this->resolveProvider($enrichedEnvelope);
            $class    = $this->classifier->classify($e->getPrevious() ?? $e);
            $duration = (hrtime(true) - $start) / 1e9;

            $this->metrics->recordDelivery($provider, 'failed', $duration);
            $this->metrics->recordDeadLetter($provider, $class);

            throw $e;

        } catch (\Throwable $e) {

            // ── Unexpected exception escaped RetryMiddleware ───────
            // Should not normally happen — record as failed and rethrow
            $provider = $this->resolveProvider($enrichedEnvelope);
            $duration = (hrtime(true) - $start) / 1e9;

            $this->metrics->recordDelivery($provider, 'failed', $duration);

            throw $e;
        }
    }
    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Determines the provider name from the envelope.
     *
     * Priority:
     * 1. SendEmailRequestStamp::providerName — the most accurate source,
     * added by SendEmailRequestMiddleware only for ScheduleDeliveryMessage.
     * 2. Message type — RescheduleDeliveryMessage always goes through the primary.
     * 3. 'unknown' — for CancelDeliveryMessage, UnsubscribeContactMessage,
     * which do not directly affect the provider.
     * Their metrics are still useful for queue lag and retry rate.
     */
    private function resolveProvider(Envelope $envelope): string
    {
        $stamp = $envelope->last(SendEmailRequestStamp::class);

        if ($stamp !== null) {
            return $stamp->request->providerName;
        }

        return match (true) {
            $envelope->getMessage() instanceof ScheduleDeliveryMessage,
                $envelope->getMessage() instanceof RescheduleDeliveryMessage => 'primary',
            default                                                          => 'unknown',
        };
    }
}

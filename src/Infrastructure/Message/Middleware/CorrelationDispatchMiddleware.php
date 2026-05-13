<?php

namespace App\Infrastructure\Message\Middleware;

use App\Infrastructure\Logging\CorrelationContext;
use App\Infrastructure\Message\Stamp\CorrelationStamp;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;

/**
 * Handles correlation context propagation across the message bus boundary.
 *
 * Two directions:
 *
 * OUTGOING (dispatch):
 *   Takes current CorrelationContext and attaches it as CorrelationStamp.
 *   The stamp is serialized with the message into RabbitMQ.
 *
 * INCOMING (consume):
 *   Reads CorrelationStamp from the envelope and restores context.
 *   Called after WorkerLifecycleSubscriber::onReceived() which
 *   already called reset() — so this is always a clean restore.
 *
 * Middleware stack order (outermost first):
 *   TelemetryMiddleware
 *   CorrelationDispatchMiddleware
 *   RetryMiddleware
 *   actual handler
 */
final class CorrelationDispatchMiddleware implements MiddlewareInterface
{
    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        if ($envelope->last(ReceivedStamp::class)) {
            $this->restoreFromStamp($envelope);
        } else {
            $envelope = $this->attachStamp($envelope);
        }

        return $stack->next()->handle($envelope, $stack);
    }

    /**
     * INCOMING: restore correlation context from stamp.
     * If no stamp found (message predates rollout),
     * initialize with a fresh correlationId — never crash.
     */
    private function restoreFromStamp(Envelope $envelope): void
    {
        $stamp = $envelope->last(CorrelationStamp::class);

        if ($stamp === null) {
            // Message was dispatched before — generate fresh context
            CorrelationContext::initialize();
            return;
        }

        CorrelationContext::initialize(
            correlationId: $stamp->correlationId,
            causationId:   $stamp->causationId,
        );

        CorrelationContext::enrich(array_filter([
            'sequenceId' => $stamp->sequenceId,
            'contactId'  => $stamp->contactId,
            'provider'   => $stamp->provider,
        ]));
    }

    /**
     * OUTGOING: read current context and attach as stamp.
     * Safe to call even if context is not initialized —
     * catches LogicException and generates a fresh correlationId.
     */
    private function attachStamp(Envelope $envelope): Envelope
    {
        try {
            $correlationId = CorrelationContext::getCorrelationId();
        } catch (\LogicException) {
            // Dispatched outside of request/worker context
            CorrelationContext::initialize();
            $correlationId = CorrelationContext::getCorrelationId();
        }

        $ctx = CorrelationContext::toArray();

        return $envelope->with(new CorrelationStamp(
            correlationId: $correlationId,
            causationId:   $ctx['causation_id'] ?? null,
            sequenceId:    $ctx['sequence_id']  ?? null,
            contactId:     $ctx['contact_id']   ?? null,
            provider:      $ctx['provider']     ?? null,
        ));
    }
}

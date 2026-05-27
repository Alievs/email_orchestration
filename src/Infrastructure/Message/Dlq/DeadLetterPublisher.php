<?php

namespace App\Infrastructure\Message\Dlq;

use Symfony\Component\Messenger\Envelope;

/**
 * Publishes unprocessable messages to a dead-letter sink for manual inspection.
 *
 * Used by FallbackChain for:
 *  - ErrorClass::SERVER_ERROR  — dead-letter + critical alert
 *  - ErrorClass::BAD_DATA      — dead-letter + warning log
 *  - ErrorClass::THROTTLE      — dead-letter (8 attempts exhausted)
 *  - ErrorClass::TIMEOUT       — dead-letter when secondary also fails
 *
 * Implementations:
 *  - RabbitMqDeadLetterPublisher  → publishes to `sequence_delivery_dead` exchange
 *  - InMemoryDeadLetterPublisher  → accumulates in memory (stress tests / unit tests)
 *
 * secondaryError is non-null only when FallbackChain::trySecondaryProvider()
 * fails — it carries the secondary provider's exception for full diagnostics.
 */
interface DeadLetterPublisher
{
    public function publish(
        Envelope $envelope,
        \Throwable $primaryError,
        ?\Throwable $secondaryError = null,
    ): void;
}

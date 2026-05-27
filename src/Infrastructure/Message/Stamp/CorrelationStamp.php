<?php

namespace App\Infrastructure\Message\Stamp;

use Symfony\Component\Messenger\Stamp\StampInterface;

/**
 * Carries correlation context across the RabbitMQ boundary.
 *
 * Attached to Envelope on dispatch (outgoing message).
 * Read from Envelope on consume (incoming message).
 *
 * This is the only mechanism that connects the correlation_id
 * of the HTTP request / webhook that triggered a message
 * to the worker that processes it — without this stamp,
 * every worker message would start a fresh unrelated correlation_id
 * and end-to-end tracing would be impossible.
 */
final class CorrelationStamp implements StampInterface
{
    public function __construct(
        public readonly string  $correlationId,
        /**
         * ID of the event/message that caused this one to be dispatched.
         * Allows building a causation chain:
         *   HTTP request → SendSequenceEmailMessage → SequenceEmailSent event
         *   each step records the previous step's ID as causationId.
         */
        public readonly ?string $causationId,
        public readonly ?string $sequenceId,
        public readonly ?string $contactId,
        public readonly ?string $provider,
    ) {}
}

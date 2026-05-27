<?php

namespace App\Domain\Event;

final class SequenceEmailSent extends DomainEvent
{
    public function __construct(
        public readonly int    $sequenceEmailId,
        public readonly int    $contactId,
        /**
         * External provider message ID.
         * Used as causation_id in callback correlation.
         * Used as idempotency key in SequenceStepCompletedHandler.
         */
        public readonly string $providerMessageId,
        public readonly string $toEmail,
    ) {
        parent::__construct('SequenceEmail', $sequenceEmailId);
    }
}

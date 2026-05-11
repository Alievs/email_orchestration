<?php

namespace App\Domain\Event;

final class SequenceStepCompleted extends DomainEvent
{
    public function __construct(
        public readonly int    $sequenceId,
        public readonly int    $stepId,
        public readonly int    $contactId,
        /**
         * Idempotency key — built from providerMessageId + callbackType.
         * Same callback delivered twice → same key → ignored by handler.
         * open | click | bounce_soft | bounce_hard
         */
        public readonly string $callbackType,
        public readonly string $providerMessageId,
    ) {
        parent::__construct('Sequence', $sequenceId);
    }
}

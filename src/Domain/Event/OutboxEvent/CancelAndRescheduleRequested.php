<?php

namespace App\Domain\Event\OutboxEvent;

use App\Domain\Event\DomainEvent;

// New outbox events (not domain events - these are infrastructure commands)
final class CancelAndRescheduleRequested extends DomainEvent
{
    public function __construct(
        public readonly int $stepId,
        public readonly int $contactId,
        public readonly int $sequenceEmailId,
    ) {
        parent::__construct('SequenceEmail', $sequenceEmailId);
    }
}

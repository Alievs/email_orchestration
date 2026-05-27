<?php

namespace App\Domain\Event;

final class SequenceArchived extends DomainEvent
{
    public function __construct(
        public readonly int $sequenceId,
    ) {
        parent::__construct('Sequence', $sequenceId);
    }
}

<?php

namespace App\Domain\Event;

final class SequencePaused extends DomainEvent
{
    public function __construct(
        public readonly int $sequenceId,
        // 'manual' — user
        // 'policy_violation' — automatic by the system
        public readonly string $reason,
    ) {
        parent::__construct('Sequence', $sequenceId);
    }
}

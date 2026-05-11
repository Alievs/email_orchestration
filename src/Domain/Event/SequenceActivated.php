<?php

namespace App\Domain\Event;

final class SequenceActivated extends DomainEvent
{
    public function __construct(
        public readonly int $sequenceId,
        public readonly int $userId,
        public readonly ?string $senderEmail,
    ) {
        parent::__construct('Sequence', $sequenceId);
    }
}

<?php

namespace App\Domain\Event;

final class SequenceEmailPublished extends DomainEvent
{
    public function __construct(
        public readonly int  $sequenceEmailId,
        /**
         * Nullable: SequenceEmail may not yet be attached
         * to a Sequence at publish time in edge cases.
         * Handler must guard against null.
         */
        public readonly ?int $sequenceId,
    ) {
        parent::__construct('SequenceEmail', $sequenceEmailId);
    }
}

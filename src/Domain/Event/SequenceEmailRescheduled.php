<?php

namespace App\Domain\Event;

use App\Domain\ValueObject\Sequence\DelayPolicy;

final class SequenceEmailRescheduled extends DomainEvent
{
    public function __construct(
        public readonly int         $sequenceEmailId,
        /**
         * Full new DelayPolicy — subscribers that manage
         * scheduled send queues need all fields to
         * recalculate nextSendAt() for pending contacts.
         */
        public readonly DelayPolicy $newDelayPolicy,
    ) {
        parent::__construct('SequenceEmail', $sequenceEmailId);
    }
}

<?php

namespace App\Domain\Event;

final class SequenceSenderUpdated extends DomainEvent
{
    public function __construct(
        public readonly int    $sequenceId,
        /**
         * New sender email after update.
         * Subscribers may want to re-validate DKIM/SPF
         * or notify the user that active campaigns
         * will use the new sender from next send.
         */
        public readonly string $senderEmail,
    ) {
        parent::__construct('Sequence', $sequenceId);
    }
}

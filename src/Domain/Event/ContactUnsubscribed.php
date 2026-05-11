<?php

namespace App\Domain\Event;

final class ContactUnsubscribed extends DomainEvent
{
    public function __construct(
        public readonly int $contactId,
        public readonly int $sequenceId,
        public readonly string $providerMessageId,
    ) {
        parent::__construct('Contact', $contactId);
    }
}

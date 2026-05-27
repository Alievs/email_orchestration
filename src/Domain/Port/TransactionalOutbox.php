<?php

namespace App\Domain\Port;

use App\Domain\Event\DomainEvent;

interface TransactionalOutbox
{
    /**
     * Writes an event to domain_events (published = 0).
     * Must be called within an active transaction.
     */
    public function append(DomainEvent $event): void;
}

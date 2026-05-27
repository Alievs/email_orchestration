<?php

namespace App\Domain\Event;

use Ramsey\Uuid\Uuid;

abstract class DomainEvent
{
    public readonly string $eventId;
    public readonly \DateTimeImmutable $occurredAt;

    public function __construct(
        public readonly string $aggregateType,
        public readonly ?int   $aggregateId,
    ) {
        $this->eventId    = Uuid::uuid4()->toString();
        $this->occurredAt = new \DateTimeImmutable();
    }
}

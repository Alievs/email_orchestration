<?php

namespace App\Domain\Port;

final class OutboxRecord
{
    public function __construct(
        public readonly int                $id,
        public readonly string             $eventType,       // FQCN event class
        public readonly string             $aggregateType,
        public readonly ?int               $aggregateId,
        public readonly array              $payload,         // decoded JSON
        public readonly \DateTimeImmutable $occurredAt,
    ) {}
}

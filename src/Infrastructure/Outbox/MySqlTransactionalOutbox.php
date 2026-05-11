<?php

namespace App\Infrastructure\Outbox;

use App\Domain\Event\DomainEvent;
use App\Domain\Port\TransactionalOutbox;
use Doctrine\DBAL\Connection;
use Symfony\Component\Serializer\SerializerInterface;

final class MySqlTransactionalOutbox implements TransactionalOutbox
{
    public function __construct(
        private readonly Connection          $connection,
        private readonly SerializerInterface $serializer,
    ) {}

    /**
     * Writes an event to domain_events (published = 0).
     * Must be called within an active transaction — atomicity
     * guaranteed by the caller (SequenceStepCompletedHandler).
     */
    public function append(DomainEvent $event): void
    {
        $this->connection->insert('domain_events', [
            'event_type'     => $event::class,
            'aggregate_type' => $event->aggregateType,
            'aggregate_id'   => $event->aggregateId,
            'payload'        => $this->serializer->serialize($event, 'json'),
            'published'      => 0,
            'occurred_at'    => $event->occurredAt->format('Y-m-d H:i:s'),
        ]);
    }
}

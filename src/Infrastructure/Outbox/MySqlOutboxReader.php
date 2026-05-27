<?php

namespace App\Infrastructure\Outbox;

use App\Domain\Port\OutboxReader;
use App\Domain\Port\OutboxRecord;
use Doctrine\DBAL\Connection;

final class MySqlOutboxReader implements OutboxReader
{
    public function __construct(
        private readonly Connection $connection,
    ) {}

    public function markPublished(int $id): void
    {
        $this->connection->update(
            'domain_events',
            [
                'published'    => 1,
                'published_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            ],
            ['id' => $id],
        );
    }

    public function fetchPendingIds(int $limit): array
    {
        return $this->connection->fetchFirstColumn(
            'SELECT id FROM domain_events
         WHERE published = 0
         ORDER BY occurred_at ASC
         LIMIT :limit',
            ['limit' => $limit],
        );
    }

    public function lockAndFetch(int $id): ?OutboxRecord
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, event_type, aggregate_type, aggregate_id, payload, occurred_at
         FROM domain_events
         WHERE id = :id AND published = 0
         FOR UPDATE SKIP LOCKED',
            ['id' => $id],
        );

        if ($row === false) {
            return null;
        }

        return new OutboxRecord(
            id:            (int) $row['id'],
            eventType:     $row['event_type'],
            aggregateType: $row['aggregate_type'],
            aggregateId:   isset($row['aggregate_id']) ? (int) $row['aggregate_id'] : null,
            payload:       json_decode($row['payload'], true, 512, JSON_THROW_ON_ERROR),
            occurredAt:    new \DateTimeImmutable($row['occurred_at']),
        );
    }
}

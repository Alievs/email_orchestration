<?php

namespace App\Infrastructure\Repository;

use App\Domain\Repository\ProcessedEventRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

final class MySqlProcessedEventRepository implements ProcessedEventRepository
{
    public function __construct(
        private readonly Connection $connection,
    ) {}

    public function exists(string $idempotencyKey): bool
    {
        return (bool) $this->connection->fetchOne(
            'SELECT 1 FROM processed_events WHERE idempotency_key = :key',
            ['key' => $idempotencyKey],
        );
    }

    /**
     * INSERT IGNORE — atomic.
     * Two workers with the same key: one gets affected=1, the other gets affected=0.
     * UniqueConstraintViolationException isn't thrown with IGNORE, but we catch it just in case.
     */
    public function tryMarkDone(string $idempotencyKey, \DateTimeImmutable $occurredAt): bool
    {
        try {
            $affected = $this->connection->executeStatement(
                'INSERT IGNORE INTO processed_events (idempotency_key, occurred_at)
                 VALUES (:key, :occurred_at)',
                [
                    'key'         => $idempotencyKey,
                    'occurred_at' => $occurredAt->format('Y-m-d H:i:s'),
                ],
            );

            return $affected > 0;
        } catch (UniqueConstraintViolationException) {
            // race condition without IGNORE - in case the dialect does not support it
            return false;
        }
    }
}

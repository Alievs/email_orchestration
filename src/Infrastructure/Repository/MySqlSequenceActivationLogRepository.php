<?php

namespace App\Infrastructure\Repository;

use App\Domain\Repository\SequenceActivationLogRepository;
use Doctrine\DBAL\Connection;

class MySqlSequenceActivationLogRepository implements SequenceActivationLogRepository
{
    public function __construct(
        private readonly Connection $connection,
    ) {}
    public function tryRecord(string $eventId, int $contactId): bool
    {
        $affected = $this->connection->executeStatement(
            'INSERT IGNORE INTO sequence_activation_log (event_id, contact_id)
         VALUES (:event_id, :contact_id)',
            ['event_id' => $eventId, 'contact_id' => $contactId],
        );

        return $affected > 0;
    }
}

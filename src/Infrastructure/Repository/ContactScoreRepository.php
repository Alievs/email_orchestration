<?php

namespace App\Infrastructure\Repository;

use Doctrine\DBAL\Connection;

final class ContactScoreRepository
{
    public function __construct(
        private readonly Connection $connection,
    ) {}

    /**
     * Idempotency: INSERT IGNORE ensures that
     * a repeated call with the same (contact_id, sequence_id, type)
     * will not create a duplicate — provided there is a UNIQUE KEY on these three fields.
     */
    public function increment(int $contactId, string $type, int $sequenceId): void
    {
        $column = match ($type) {
            'open'  => 'score_open',
            'click' => 'score_click',
            default => throw new \UnexpectedValueException(
                "Unknown score type: {$type}"
            ),
        };

        // Atomic upsert: the first call creates a string,
        // the second increments the counter
        $this->connection->executeStatement(
            "INSERT INTO contact_sequence_scores (contact_id, sequence_id, {$column})
             VALUES (:contact_id, :sequence_id, 1)
             ON DUPLICATE KEY UPDATE {$column} = {$column} + 1",
            [
                'contact_id'  => $contactId,
                'sequence_id' => $sequenceId,
            ],
        );
    }
}

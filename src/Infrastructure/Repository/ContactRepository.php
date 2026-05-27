<?php

namespace App\Infrastructure\Repository;

use App\Domain\Entity\Contact;
use Doctrine\DBAL\Connection;
use App\Infrastructure\Exception\DatabaseException;

final class ContactRepository
{
    public function __construct(
        private readonly Connection $connection,
    ) {}

    public function markHardBounced(int $contactId): void
    {
        try {
            $this->connection->executeStatement(
                "UPDATE contacts
                 SET last_bounce_type = 'hard',
                     updated_at       = NOW()
                 WHERE id = :id",
                ['id' => $contactId],
            );
        } catch (\Throwable $e) {
            throw DatabaseException::fromDbal($e);
        }
    }

    public function markGloballyUnsubscribed(int $contactId): void
    {
        try {
            $this->connection->executeStatement(
                "UPDATE contacts
                 SET is_unsubscribed  = 1,
                     last_bounce_type = 'complaint',
                     updated_at       = NOW()
                 WHERE id = :id",
                ['id' => $contactId],
            );
        } catch (\Throwable $e) {
            throw DatabaseException::fromDbal($e);
        }
    }

    /**
     * Used in DbalSchedulingDataQuery as an alternative path,
     * if the full Contact entity is needed, not just scalars.
     */
    public function find(int $contactId): ?Contact
    {
        try {
            $row = $this->connection->fetchAssociative(
                'SELECT id, email, first_name, last_name,
                        is_unsubscribed, last_bounce_type, score
                 FROM contacts
                 WHERE id = :id',
                ['id' => $contactId],
            );
        } catch (\Throwable $e) {
            throw DatabaseException::fromDbal($e);
        }

        if ($row === false) {
            return null;
        }

        return new Contact(
            (int)  $row['id'],
            $row['email'],
            $row['first_name'],
            $row['last_name'],
            (bool) $row['is_unsubscribed'],
            $row['last_bounce_type'],
            (int)  $row['score'],
        );
    }
}

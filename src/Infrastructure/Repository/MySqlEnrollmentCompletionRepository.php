<?php

namespace App\Infrastructure\Repository;

use App\Domain\Port\EnrollmentCompletionRepository;
use Doctrine\DBAL\Connection;

final class MySqlEnrollmentCompletionRepository implements EnrollmentCompletionRepository
{
    public function __construct(
        private readonly Connection $connection,
    ) {}

    public function markCompleted(int $sequenceId, int $contactId): void
    {
        $this->connection->executeStatement(
            "UPDATE sequence_contacts
             SET status = 'completed', updated_at = NOW()
             WHERE sequence_id = :seq
               AND contact_id  = :contact
               AND status      = 'active'",
            ['seq' => $sequenceId, 'contact' => $contactId],
        );
    }
}

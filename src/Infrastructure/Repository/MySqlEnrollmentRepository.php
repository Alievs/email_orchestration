<?php

namespace App\Infrastructure\Repository;

use App\Domain\Port\SequenceEnrollmentRepository;
use Doctrine\DBAL\Connection;

final class MySqlEnrollmentRepository implements SequenceEnrollmentRepository
{
    public function __construct(
        private readonly Connection $connection,
    ) {}

    /**
     * current_step_id IS NULL = enrolled, The first delivery is not yet scheduled.
     */
    public function findUnstartedBySequence(int $sequenceId): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT contact_id AS contactId
             FROM sequence_contacts
             WHERE sequence_id = :seq
               AND status      = :status
               AND current_step_id IS NULL',
            ['seq' => $sequenceId, 'status' => 'active'],
        );
    }

    /**
     * status = 'paused' — contacts paused by the campaign.
     * current_step_id is guaranteed to be NOT NULL for these rows.
     */
    public function findPausedBySequence(int $sequenceId): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT contact_id      AS contactId,
                    current_step_id AS stepId
             FROM sequence_contacts
             WHERE sequence_id = :seq
               AND status      = :status',
            ['seq' => $sequenceId, 'status' => 'paused'],
        );
    }

    /**
     * Actively waiting for a specific step - for SequenceEmailRescheduledHandler.
     */
    public function findActiveAtStep(int $stepId): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT contact_id AS contactId
             FROM sequence_contacts
             WHERE current_step_id = :step
               AND status          = :status',
            ['step' => $stepId, 'status' => 'active'],
        );
    }

    public function pauseActiveEnrollments(int $sequenceId): void
    {
        $this->connection->executeStatement(
            "UPDATE sequence_contacts
             SET status = 'paused'
             WHERE sequence_id = :seq
               AND status      = 'active'",
            ['seq' => $sequenceId],
        );
    }

    public function resumePausedEnrollments(int $sequenceId): void
    {
        $this->connection->executeStatement(
            "UPDATE sequence_contacts
             SET status = 'active'
             WHERE sequence_id = :seq
               AND status      = 'paused'",
            ['seq' => $sequenceId],
        );
    }

    /**
     * Terminal state – we move all uncompleted enrollments to 'completed'.
     * We leave unsubscribed and bounced alone – they have their own semantics.
     */
    public function finalizeAllEnrollments(int $sequenceId): void
    {
        $this->connection->executeStatement(
            "UPDATE sequence_contacts
             SET status = 'completed'
             WHERE sequence_id = :seq
               AND status NOT IN ('completed', 'unsubscribed', 'bounced')",
            ['seq' => $sequenceId],
        );
    }

    public function findActiveBySequence(int $sequenceId): array
    {
        return $this->connection->fetchAllAssociative(
            'SELECT contact_id      AS contactId,
                current_step_id AS stepId
         FROM sequence_contacts
         WHERE sequence_id      = :seq
           AND status           = :status
           AND current_step_id IS NOT NULL',
            ['seq' => $sequenceId, 'status' => 'active'],
        );
    }
}

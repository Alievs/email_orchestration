<?php

namespace App\Domain\Port;
/**
 * Read/write port for sequence_contacts table.
 * All methods operate on enrollment records, not domain entities —
 * handlers need IDs only, not hydrated aggregates.
 */
interface SequenceEnrollmentRepository
{
    /**
     * Contacts enrolled but never started: current_step_id IS NULL, status = 'active'.
     * Used on first sequence activation to schedule step-1 deliveries.
     *
     * @return list<array{contactId: int}>
     */
    public function findUnstartedBySequence(int $sequenceId): array;

    /**
     * Contacts paused by a sequence-level pause: status = 'paused'.
     * Used on reactivation — we resume from the step they were waiting on.
     * current_step_id IS NOT NULL guaranteed for these rows.
     *
     * @return list<array{contactId: int, stepId: int}>
     */
    public function findPausedBySequence(int $sequenceId): array;

    /**
     * Contacts actively waiting at a specific step: current_step_id = $stepId, status = 'active'.
     * Used by SequenceEmailRescheduledHandler to cancel + re-schedule.
     *
     * @return list<array{contactId: int}>
     */
    public function findActiveAtStep(int $stepId): array;

    /**
     * Flip all status='active' enrollments → 'paused' for the sequence.
     * Called atomically inside SequencePausedHandler transaction.
     */
    public function pauseActiveEnrollments(int $sequenceId): void;

    /**
     * Flip all status='paused' enrollments → 'active' for the sequence.
     * Called atomically inside SequenceActivatedHandler on reactivation.
     */
    public function resumePausedEnrollments(int $sequenceId): void;

    /**
     * Mark all non-terminal enrollments as 'completed' for an archived sequence.
     * Terminal: no resume, no re-enroll possible.
     * We use 'completed' from the existing enum rather than a new status —
     * archived sequence = all campaigns are done for these contacts.
     */
    public function finalizeAllEnrollments(int $sequenceId): void;

    /**
     * Contacts actively waiting at any step: status = 'active', current_step_id IS NOT NULL.
     * Used by SequenceArchivedHandler and SequencePausedHandler to cancel pending deliveries.
     *
     * @return list<array{contactId: int, stepId: int}>
     */
    public function findActiveBySequence(int $sequenceId): array;
}

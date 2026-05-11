<?php

namespace App\Application\EventHandler;

use App\Domain\Event\SequenceArchived;
use App\Domain\Port\DeliveryScheduler;
use App\Domain\Port\SequenceEnrollmentRepository;
use App\Domain\Port\TransactionManager;
use App\Domain\Repository\ProcessedEventRepository;
use Psr\Log\LoggerInterface;

/**
 * Triggered when a Sequence transitions to 'archived' (terminal state).
 *
 * Differs from SequencePausedHandler in two ways:
 *
 *   1. Scope — we cancel BOTH active and paused enrollments.
 *      A sequence may be archived from 'paused' state directly,
 *      so paused contacts also have no future.
 *
 *   2. Finality — enrollment status is set to 'completed' (terminal),
 *      not 'paused'. SequenceActivatedHandler will never run again
 *      for this sequence (SequenceStatus::ARCHIVED has no transitions),
 *      but we make the enrollment state explicit rather than leaving
 *      stale 'active' rows in the table.
 *
 * Idempotency key: sequence_archived.{sequenceId}
 *   Unlike pause, archive is terminal — it can happen exactly once per sequence.
 *   We use sequenceId (not eventId) as the key so a redelivered event
 *   from the bus is safely ignored.
 */
final class SequenceArchivedHandler
{
    public function __construct(
        private readonly ProcessedEventRepository  $processed,
        private readonly TransactionManager        $transaction,
        private readonly SequenceEnrollmentRepository $contacts,
        private readonly DeliveryScheduler         $scheduler,
        private readonly LoggerInterface           $logger,
    ) {}

    public function __invoke(SequenceArchived $event): void
    {
        // Terminal event — keyed on sequenceId, not eventId.
        // Safe because the status machine prevents a second SequenceArchived
        // for the same sequence (archived has no outgoing transitions).
        $idempotencyKey = sprintf('sequence_archived.%d', $event->sequenceId);

        $cancelled = $this->transaction->run(
            function () use ($event, $idempotencyKey): int {
                if (!$this->processed->tryMarkDone($idempotencyKey, $event->occurredAt)) {
                    return 0;
                }

                $count = 0;

                // Cancel deliveries for contacts still actively waiting at a step.
                // (sequence archived from 'active' state)
                $active = $this->contacts->findActiveBySequence($event->sequenceId); // pending в RabbitMQ
                foreach ($active as ['contactId' => $contactId, 'stepId' => $stepId]) {
                    $this->scheduler->cancel($stepId, $contactId);
                    $count++;
                }

                // Also cancel paused contacts.
                // (sequence archived from 'paused' state — these had no pending
                // deliveries in RabbitMQ, but cancel() is a no-op for them,
                // so calling it is safe and keeps the code symmetric)
                $paused = $this->contacts->findPausedBySequence($event->sequenceId);
                foreach ($paused as ['contactId' => $contactId, 'stepId' => $stepId]) {
                    $this->scheduler->cancel($stepId, $contactId);
                    $count++;
                }

                // Finalize all enrollments — terminal, no resume possible.
                // Sets status = 'completed' for any non-terminal enrollment row.
                $this->contacts->finalizeAllEnrollments($event->sequenceId);

                return $count;
            }
        );

        if ($cancelled === 0) {
            $this->logger->info('sequence.archived.duplicate_or_no_contacts', [
                'event_id'    => $event->eventId,
                'sequence_id' => $event->sequenceId,
            ]);
            return;
        }

        $this->logger->info('sequence.archived.finalized', [
            'event_id'    => $event->eventId,
            'sequence_id' => $event->sequenceId,
            'cancelled'   => $cancelled,
        ]);
    }
}

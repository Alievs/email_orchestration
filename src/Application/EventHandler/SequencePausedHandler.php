<?php

namespace App\Application\EventHandler;

use App\Domain\Event\SequencePaused;
use App\Domain\Port\DeliveryScheduler;
use App\Domain\Port\SequenceEnrollmentRepository;
use App\Domain\Port\TransactionManager;
use App\Domain\Repository\ProcessedEventRepository;
use Psr\Log\LoggerInterface;

/**
 * Triggered when a Sequence transitions to 'paused'.
 *
 * Responsibility:
 *   1. Cancel all pending deliveries for active contacts in this sequence.
 *   2. Flip their enrollment status to 'paused' so SequenceActivatedHandler
 *      can resume them from the correct step on reactivation.
 *
 * Why cancel rather than delay:
 *   A paused sequence may stay paused indefinitely. Keeping messages
 *   in RabbitMQ with a TTL would silently drop them. Explicit cancel
 *   + re-schedule on resume gives full control over timing.
 *
 * Idempotency key: sequence_paused.{eventId}
 *   SequencePaused carries a reason ('manual' | 'policy_violation').
 *   A sequence can be paused multiple times (active → paused → active → paused).
 *   eventId (UUID per pause call) ensures each pause is processed exactly once.
 */
final class SequencePausedHandler
{
    public function __construct(
        private readonly ProcessedEventRepository  $processed,
        private readonly TransactionManager        $transaction,
        private readonly SequenceEnrollmentRepository $contacts,
        private readonly DeliveryScheduler         $scheduler,
        private readonly LoggerInterface           $logger,
    ) {}

    public function __invoke(SequencePaused $event): void
    {
        $idempotencyKey = sprintf('sequence_paused.%s', $event->eventId);

        $cancelled = $this->transaction->run(
            function () use ($event, $idempotencyKey): int {
                if (!$this->processed->tryMarkDone($idempotencyKey, $event->occurredAt)) {
                    return 0;
                }

                // Find all contacts actively waiting at some step.
                // These are the ones with pending scheduled deliveries in RabbitMQ.
                $active = $this->contacts->findActiveBySequence($event->sequenceId);

                // Cancel their pending deliveries before flipping status,
                // so there's no window where status='paused' but delivery still fires.
                foreach ($active as ['contactId' => $contactId, 'stepId' => $stepId]) {
                    $this->scheduler->cancel($stepId, $contactId);
                }

                // Atomic flip: active → paused in enrollment table.
                // Stores current_step_id so resume knows where to continue.
                $this->contacts->pauseActiveEnrollments($event->sequenceId);

                return count($active);
            }
        );

        if ($cancelled === 0) {
            $this->logger->info('sequence.paused.duplicate_or_no_active', [
                'event_id'    => $event->eventId,
                'sequence_id' => $event->sequenceId,
                'reason'      => $event->reason,
            ]);
            return;
        }

        $this->logger->info('sequence.paused.deliveries_cancelled', [
            'event_id'    => $event->eventId,
            'sequence_id' => $event->sequenceId,
            'reason'      => $event->reason,
            'cancelled'   => $cancelled,
        ]);
    }
}

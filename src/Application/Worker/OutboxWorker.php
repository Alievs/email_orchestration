<?php

namespace App\Application\Worker;

use App\Domain\Event\ContactUnsubscribed;
use App\Domain\Event\OutboxEvent\CancelAndRescheduleRequested;
use App\Domain\Event\SequenceEmailSent;
use App\Domain\Event\SequenceStepCompleted;
use App\Domain\Port\DeliveryScheduler;
use App\Domain\Port\EnrollmentCompletionRepository;
use App\Domain\Port\OutboxReader;
use App\Domain\Port\OutboxRecord;
use App\Domain\Port\SchedulingDataQuery;
use App\Domain\Port\TransactionManager;
use App\Infrastructure\Repository\ContactScoreRepository;
use Psr\Log\LoggerInterface;

final class OutboxWorker
{
    public function __construct(
        private readonly OutboxReader                   $reader,
        private readonly ContactScoreRepository         $scores,
        private readonly DeliveryScheduler              $scheduler,
        private readonly SchedulingDataQuery            $data,
        private readonly TransactionManager             $transaction,
        private readonly EnrollmentCompletionRepository $enrollment,
        private readonly LoggerInterface                $logger,
    ) {}

    /**
     * Two levels:
     * 1. fetchPendingIds() — no locks, just a list of pending record IDs.
     * 2. For each ID — a separate transaction: lockAndFetch + handle + markPublished.
     *
     * A failure of one record rolls back only its transaction.
     * Other records are unaffected — there is no general rollback for the entire batch.
     *
     * FOR UPDATE SKIP LOCKED is active within each per-record transaction:
     * A parallel worker will receive a SKIP on an already locked record and skip it.
     */
    public function run(int $batchSize = 100): void
    {
        $ids = $this->reader->fetchPendingIds($batchSize);

        foreach ($ids as $id) {
            try {
                $processed = $this->transaction->run(function () use ($id): bool {
                    // SELECT FOR UPDATE SKIP LOCKED — lock on one record
                    // Returns null if another worker has already taken this record
                    $record = $this->reader->lockAndFetch($id);

                    if ($record === null) {
                        return false;
                    }

                    $this->handle($record);
                    $this->reader->markPublished($record->id);

                    return true;
                });

                if ($processed) {
                    $this->logger->info('outbox.worker.processed', [
                        'record_id' => $id,
                    ]);
                } else {
                    $this->logger->info('outbox.worker.skipped_locked', [
                        'record_id' => $id,
                    ]);
                }
            } catch (\Throwable $e) {
                // The transaction was rolled back only for this id.
                // published=0 remains - the next cycle will try again.
                $this->logger->error('outbox.worker.failed', [
                    'record_id' => $id,
                    'error'     => $e->getMessage(),
                ]);
            }
        }
    }

    // ── Routing ───────────────────────────────────────────────────────────────

    /**
     * Routing by eventType - each event type is handled by its own method.
     * Adding a new event = new case + new private method.
     * Match without default will prevent you from forgetting to add a case for a new eventType.
     */
    private function handle(OutboxRecord $record): void
    {
        match ($record->eventType) {
            SequenceStepCompleted::class => $this->handleStepCompleted($record),
            SequenceEmailSent::class            => $this->handleEmailSent($record),
            ContactUnsubscribed::class   => $this->handleContactUnsubscribed($record),
            CancelAndRescheduleRequested::class => $this->handleCancelAndReschedule($record),
            default => throw new \UnexpectedValueException(
                sprintf(
                    'Unknown event type "%s" in outbox, record_id=%d',
                    $record->eventType,
                    $record->id,
                )
            ),
        };
    }

    // ── Handlers ──────────────────────────────────────────────────────────────

    /**
     * open/click   → increment contact score
     * bounce_soft  → reschedule delivery (retry)
     * bounce_hard  → unsubscribe contact from sequence
     */
    private function handleStepCompleted(OutboxRecord $record): void
    {
        $p = $record->payload;

        $callbackType = $p['callbackType']
            ?? throw new \UnexpectedValueException(
                sprintf('Missing callbackType in outbox payload, record_id=%d', $record->id)
            );

        match ($callbackType) {
            'open',
            'click'       => $this->scores->increment(
                contactId:  $this->requireInt($p, 'contactId', $record->id),
                type:       $callbackType,
                sequenceId: $this->requireInt($p, 'sequenceId', $record->id),
            ),
            'bounce_soft' => $this->scheduler->reschedule(
                stepId:    $this->requireInt($p, 'stepId', $record->id),
                contactId: $this->requireInt($p, 'contactId', $record->id),
            ),
            'bounce_hard' => $this->scheduler->unsubscribe(
                contactId:  $this->requireInt($p, 'contactId', $record->id),
                sequenceId: $this->requireInt($p, 'sequenceId', $record->id),
            ),
            default => throw new \UnexpectedValueException(
                sprintf(
                    'Unknown callbackType "%s" in outbox payload, record_id=%d',
                    $callbackType,
                    $record->id,
                )
            ),
        };
    }

    /**
     * An explicit unsubscribe from a contact (not a technical bounce).
     * Semantically different from bounce_hard: this is a conscious choice by the contact.
     * The side effect is the same—remove from the sequence—but the source and audit are different.
     */
    private function handleContactUnsubscribed(OutboxRecord $record): void
    {
        $p = $record->payload;

        $this->scheduler->unsubscribe(
            contactId:  $this->requireInt($p, 'contactId', $record->id),
            sequenceId: $this->requireInt($p, 'sequenceId', $record->id),
        );
    }

    private function handleCancelAndReschedule(OutboxRecord $record): void
    {
        $p     = $record->payload;
        $email = $this->data->findEmailById($this->requireInt($p, 'sequenceEmailId', $record->id));

        if ($email === null) {
            return; // email deleted between recording and processing — skip
        }

        $contact = $this->data->findContact($this->requireInt($p, 'contactId', $record->id));

        if ($contact === null || $contact->isUnsubscribed()) {
            return;
        }

        // cancel is idempotent - retry is safe
        $this->scheduler->cancel(
            $this->requireInt($p, 'stepId', $record->id),
            $contact->getIdValue(),
        );

        // schedule is idempotent via DelayStamp + contactId
        $this->scheduler->schedule($email, $contact);
    }

    private function handleEmailSent(OutboxRecord $record): void
    {
        $p = $record->payload;

        $sentEmailId = $this->requireInt($p, 'sequenceEmailId', $record->id);
        $contactId   = $this->requireInt($p, 'contactId',       $record->id);

        // Need order_id of current step to find next one
        $currentEmail = $this->data->findEmailById($sentEmailId);
        if ($currentEmail === null) {
            return; // email deleted - skip
        }

        $contact = $this->data->findContact($contactId);
        if ($contact === null || $contact->isUnsubscribed()) {
            return;
        }

        $nextEmail = $this->data->findNextEmailInSequence(
            sequenceId:   $currentEmail->getSequence()->getIdValue(),
            afterOrderId: $currentEmail->getStep()->getOrderId(),
        );

        if ($nextEmail === null) {
            $this->enrollment->markCompleted(
                sequenceId: $currentEmail->getSequence()->getIdValue(),
                contactId:  $contactId,
            );
            // The final step — enrollment complete.
            $this->logger->info('outbox.email_sent.sequence_completed', [
                'contact_id'          => $contactId,
                'last_sequence_email' => $sentEmailId,
            ]);
            return;
        }

        $this->scheduler->schedule($nextEmail, $contact);

        $this->logger->info('outbox.email_sent.next_step_scheduled', [
            'contact_id'          => $contactId,
            'next_sequence_email' => $nextEmail->getIdValue(),
        ]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Explicit validation of the payload key.
     * Crash with a clear message instead of the silent "Undefined array key"
     * somewhere deeper in scores->increment() or scheduler->reschedule().
     */
    private function requireInt(array $payload, string $key, int $recordId): int
    {
        if (!array_key_exists($key, $payload)) {
            throw new \UnexpectedValueException(
                sprintf(
                    'Missing required payload key "%s", record_id=%d',
                    $key,
                    $recordId,
                )
            );
        }

        return (int) $payload[$key];
    }
}

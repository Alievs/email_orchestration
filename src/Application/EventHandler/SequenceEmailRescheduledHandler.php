<?php

namespace App\Application\EventHandler;

use App\Domain\Event\OutboxEvent\CancelAndRescheduleRequested;
use App\Domain\Event\SequenceEmailRescheduled;
use App\Domain\Port\SchedulingDataQuery;
use App\Domain\Port\SequenceEnrollmentRepository;
use App\Domain\Port\TransactionalOutbox;
use App\Domain\Port\TransactionManager;
use App\Domain\Repository\ProcessedEventRepository;
use Psr\Log\LoggerInterface;

/**
 * Triggered when a SequenceEmail's DelayPolicy is updated via SequenceEmail::reschedule().
 *
 * Responsibility:
 * For every contact currently waiting at this email's step, write to the outbox.
 * CancelAndRescheduleRequested intent. OutboxWorker will execute cancel + schedule.
 * Atomically in terms of retry: if the worker fails between cancel and schedule,
 * the outbox entry is not marked with published=1 and will be retried.
 *
 * Why the direct DeliveryScheduler call was removed:
 * cancel() and schedule() are two independent RabbitMQ operations outside a transaction.
 * A failure between them leaves the contact without delivery forever.
 * Outbox guarantees at-least-once execution of both operations as a single operation.
 *
 * Idempotency key: email_rescheduled.{eventId}
 * One eventId = one DelayPolicy change. Retry delivery → tryMarkDone
 * returns false → outbox entries are not duplicated.
 */
final class SequenceEmailRescheduledHandler
{
    public function __construct(
        private readonly ProcessedEventRepository     $processed,
        private readonly TransactionManager           $transaction,
        private readonly SequenceEnrollmentRepository $contacts,
        private readonly SchedulingDataQuery          $data,
        private readonly TransactionalOutbox          $outbox,
        private readonly LoggerInterface              $logger,
    ) {}

    public function __invoke(SequenceEmailRescheduled $event): void
    {
        $idempotencyKey = sprintf('email_rescheduled.%s', $event->eventId);

        $queued = $this->transaction->run(
            function () use ($event, $idempotencyKey): int {
                if (!$this->processed->tryMarkDone($idempotencyKey, $event->occurredAt)) {
                    return 0;
                }

                $email = $this->data->findEmailById($event->sequenceEmailId);

                if ($email === null) {
                    $this->logger->warning('email.rescheduled.email_not_found', [
                        'event_id'          => $event->eventId,
                        'sequence_email_id' => $event->sequenceEmailId,
                    ]);
                    return 0;
                }

                $stepId  = $email->getStep()->getIdValue();
                $pending = $this->contacts->findActiveAtStep($stepId);
                $count   = 0;

                foreach ($pending as ['contactId' => $contactId]) {
                    $contact = $this->data->findContact($contactId);

                    if ($contact === null || $contact->isUnsubscribed()) {
                        $this->logger->warning('email.rescheduled.contact_skipped', [
                            'sequence_email_id' => $event->sequenceEmailId,
                            'contact_id'        => $contactId,
                            'reason'            => $contact === null ? 'not_found' : 'unsubscribed',
                        ]);
                        continue;
                    }

                    // cancel + schedule записываются как одно намерение в outbox
                    // атомично с tryMarkDone в рамках этой транзакции.
                    // OutboxWorker исполнит их с гарантией at-least-once.
                    $this->outbox->append(new CancelAndRescheduleRequested(
                        stepId:          $stepId,
                        contactId:       $contact->getIdValue(),
                        sequenceEmailId: $email->getIdValue(),
                    ));

                    $count++;
                }

                return $count;
            }
        );

        if ($queued === 0) {
            $this->logger->info('email.rescheduled.duplicate_or_no_pending', [
                'event_id'          => $event->eventId,
                'sequence_email_id' => $event->sequenceEmailId,
            ]);
            return;
        }

        $this->logger->info('email.rescheduled.outbox_queued', [
            'event_id'          => $event->eventId,
            'sequence_email_id' => $event->sequenceEmailId,
            'queued'            => $queued,
            'new_delay_value'   => $event->newDelayPolicy->getDelayValue(),
            'new_delay_type'    => $event->newDelayPolicy->getDelayType()->getValue(),
        ]);
    }
}

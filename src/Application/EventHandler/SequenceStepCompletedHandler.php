<?php

namespace App\Application\EventHandler;

use App\Domain\Event\SequenceStepCompleted;
use App\Domain\Port\TransactionalOutbox;
use App\Domain\Port\TransactionManager;
use App\Domain\Repository\ProcessedEventRepository;
use Psr\Log\LoggerInterface;

final class SequenceStepCompletedHandler
{
    public function __construct(
        private readonly ProcessedEventRepository $processed,
        private readonly TransactionalOutbox      $outbox,
        private readonly TransactionManager       $transaction,
        private readonly LoggerInterface         $logger,
    ) {}

    public function __invoke(SequenceStepCompleted $event): void
    {
        /**
         * Idempotency check — provider webhooks are at-least-once.
         * Same open/click/bounce can arrive multiple times.
         * Key combines providerMessageId + callbackType so that
         * 'open' and 'click' on the same message are treated separately.
         */
        $idempotencyKey = sprintf(
            'step_completed.%s.%s',
            $event->providerMessageId,
            $event->callbackType
        );

        $recorded = $this->transaction->run(
            function () use ($event, $idempotencyKey): bool {
                if (!$this->processed->tryMarkDone($idempotencyKey, $event->occurredAt)) {
                    return false; // double - exit without outbox recording
                }

                // We record the intention in the same transaction
                $this->outbox->append($event);

                return true;
            }
        );

        if (!$recorded) {
            $this->logger->info('sequence.step_completed.duplicate_ignored', [
                'event_id'        => $event->eventId,
                'idempotency_key' => $idempotencyKey,
            ]);
            return;
        }

        $this->logger->info('sequence.step_completed.outbox_recorded', [
            'event_id'        => $event->eventId,
            'idempotency_key' => $idempotencyKey,
            'callback_type'   => $event->callbackType,
        ]);
    }
}

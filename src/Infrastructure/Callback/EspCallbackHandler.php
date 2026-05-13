<?php

namespace App\Infrastructure\Callback;

use App\Application\EventHandler\SequenceStepCompletedHandler;
use App\Domain\Event\ContactUnsubscribed;
use App\Domain\Event\SequenceStepCompleted;
use App\Domain\Port\CallbackHandler;
use App\Domain\Port\TransactionalOutbox;
use App\Domain\Port\TransactionManager;
use App\Domain\Repository\ProcessedEventRepository;
use App\Infrastructure\Telemetry\SequenceMetricsCollector;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;

final class EspCallbackHandler implements CallbackHandler
{
    public function __construct(
        private readonly Connection                    $connection,
        private readonly SequenceStepCompletedHandler $stepCompletedHandler,
        private readonly TransactionalOutbox           $outbox,
        private readonly ProcessedEventRepository      $processed,
        private readonly TransactionManager            $transaction,
        private readonly SequenceMetricsCollector      $metrics,
        private readonly LoggerInterface              $logger,
    ) {}

    public function onOpen(string $providerMessageId, int $contactId): void
    {
        $this->dispatchStepCompleted($providerMessageId, $contactId, 'open');
    }

    public function onClick(string $providerMessageId, int $contactId, string $url): void
    {
        $this->dispatchStepCompleted($providerMessageId, $contactId, 'click', $url);
    }

    public function onBounceSoft(string $providerMessageId, int $contactId): void
    {
        $this->dispatchStepCompleted($providerMessageId, $contactId, 'bounce_soft');
    }

    public function onBounceHard(string $providerMessageId, int $contactId): void
    {
        $this->dispatchStepCompleted($providerMessageId, $contactId, 'bounce_hard');
    }

    public function onUnsubscribe(string $providerMessageId, int $contactId): void
    {
        $correlation = $this->findCorrelation($providerMessageId);

        if ($correlation === null) {
            $this->logger->warning('callback.unsubscribe.correlation_not_found', [
                'provider_message_id' => $providerMessageId,
                'contact_id'          => $contactId,
            ]);
            return;
        }

        // Idempotency key is separate from step_completed
        $idempotencyKey = sprintf('contact_unsubscribed.%s', $providerMessageId);

        $recorded = $this->transaction->run(
            function () use ($providerMessageId, $contactId, $correlation, $idempotencyKey): bool {
                $event = new ContactUnsubscribed(
                    contactId:         $contactId,
                    sequenceId:        (int) $correlation['sequence_id'],
                    providerMessageId: $providerMessageId,
                );

                if (!$this->processed->tryMarkDone($idempotencyKey, $event->occurredAt)) {
                    return false;
                }

                $this->recordCallback($providerMessageId, $contactId, 'unsubscribe');
                $this->outbox->append($event);

                return true;
            }
        );

        if (!$recorded) {
            $this->metrics->recordCallback(
                provider:  $this->resolveProvider($providerMessageId),
                type:      'unsubscribe',
                duplicate: true,
            );

            $this->logger->info('callback.unsubscribe.duplicate_ignored', [
                'provider_message_id' => $providerMessageId,
                'contact_id'          => $contactId,
            ]);
            return;
        }

        $this->metrics->recordCallback(
            provider:  $this->resolveProvider($providerMessageId),
            type:      'unsubscribe',
            duplicate: false,
        );

        $this->logger->info('callback.unsubscribe.processed', [
            'provider_message_id' => $providerMessageId,
            'contact_id'          => $contactId,
            'sequence_id'         => $correlation['sequence_id'],
        ]);
    }

    // ── Internal ──────────────────────────────────────────────────────────────

    private function dispatchStepCompleted(
        string  $providerMessageId,
        int     $contactId,
        string  $callbackType,
        ?string $url = null,
    ): void {
        $correlation = $this->findCorrelation($providerMessageId);

        if ($correlation === null) {
            $this->logger->warning('callback.correlation_not_found', [
                'provider_message_id' => $providerMessageId,
                'contact_id'          => $contactId,
                'callback_type'       => $callbackType,
            ]);
            return;
        }

        // Audit log: INSERT IGNORE — repeating the webhook does not create a duplicate
        $this->recordCallback($providerMessageId, $contactId, $callbackType, $url);

        // Idempotency is further ensured by SequenceStepCompletedHandler
        // via processed_events + tryMarkDone
        $event = new SequenceStepCompleted(
            sequenceId:        $correlation['sequence_id'],
            stepId:            $correlation['step_id'],
            contactId:         $contactId,
            callbackType:      $callbackType,
            providerMessageId: $providerMessageId,
        );

        // We check before calling the handler to correctly mark the duplicate
        $idempotencyKey = sprintf(
            'step_completed.%s.%s',
            $providerMessageId,
            $callbackType,
        );
        $isDuplicate = $this->processed->exists($idempotencyKey);

        ($this->stepCompletedHandler)($event);

        $this->metrics->recordCallback(
            provider:  $this->resolveProvider($providerMessageId),
            type:      $callbackType,
            duplicate: $isDuplicate,
        );
    }

    /**
     * providerMessageId → sequenceId + stepId.
     * JOIN via sequence_emails since sent_log stores sequence_email_id, not step_id directly.
     */
    private function findCorrelation(string $providerMessageId): ?array
    {
        return $this->connection->fetchAssociative(
            'SELECT e.sequence_id, e.step_id
             FROM sequence_email_sent_log l
             JOIN sequence_emails e ON e.id = l.sequence_email_id
             WHERE l.provider_message_id = :pmid',
            ['pmid' => $providerMessageId],
        ) ?: null;
    }

    /**
     * Audit log for raw webhooks. Non-critical – failure should not block processing.
     * UNIQUE KEY (provider_message_id, callback_type) prevents duplicates.
     */
    private function recordCallback(
        string  $providerMessageId,
        int     $contactId,
        string  $callbackType,
        ?string $url = null,
    ): void {
        try {
            $this->connection->executeStatement(
                'INSERT IGNORE INTO sequence_contact_callbacks
                     (provider_message_id, contact_id, callback_type, url)
                 VALUES (:pmid, :contact_id, :type, :url)',
                [
                    'pmid'       => $providerMessageId,
                    'contact_id' => $contactId,
                    'type'       => $callbackType,
                    'url'        => $url,
                ],
            );
        } catch (\Throwable $e) {
            $this->logger->error('callback.audit_record_failed', [
                'provider_message_id' => $providerMessageId,
                'callback_type'       => $callbackType,
                'error'               => $e->getMessage(),
            ]);
        }
    }

    private function resolveProvider(string $providerMessageId): string
    {
        if (str_starts_with($providerMessageId, 'stress-secondary-')) {
            return 'secondary';
        }

        return 'primary';
    }
}

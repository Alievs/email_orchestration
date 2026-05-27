<?php

namespace App\Infrastructure\Message\Handler;

use App\Domain\Event\SequenceEmailSent;
use App\Domain\Port\EmailProvider;
use App\Domain\Port\SchedulingDataQuery;
use App\Domain\Port\SendEmailRequest;
use App\Domain\Port\TransactionalOutbox;
use App\Domain\Port\TransactionManager;
use App\Infrastructure\Logging\CorrelationContext;
use App\Infrastructure\Message\ScheduleDeliveryMessage;
use App\Infrastructure\Telemetry\SequenceMetricsCollector;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class ScheduleDeliveryMessageHandler
{
    public function __construct(
        private readonly SchedulingDataQuery      $data,
        private readonly EmailProvider            $provider,
        private readonly TransactionalOutbox      $outbox,
        private readonly SequenceMetricsCollector $metrics,
        private readonly TransactionManager       $transaction,
        private readonly Connection               $connection,
        private readonly LoggerInterface          $logger,
    ) {}

    public function __invoke(ScheduleDeliveryMessage $message): void
    {
        $email   = $this->data->findEmailById($message->sequenceEmailId);
        $contact = $this->data->findContact($message->contactId);

        // Guard: The contact may have unsubscribed while the message was in the queue.
        if ($email === null || $contact === null || $contact->isUnsubscribed()) {
            $this->logger->info('schedule.skipped', [
                'sequence_email_id' => $message->sequenceEmailId,
                'contact_id'        => $message->contactId,
                'reason'            => $email === null    ? 'email_not_found'
                    : ($contact === null  ? 'contact_not_found'
                        : 'unsubscribed'),
            ]);
            return;
        }
        $sequence = $email->getSequence();
        CorrelationContext::enrich([
            'sequenceId' => $sequence->getIdValue(),
            'contactId'  => $contact->getIdValue(),
            'provider'   => 'primary',
        ]);

        $subject = $email->getSubject();
        $content = $email->getContent();
        if ($subject === null || $content === null) {
            $this->logger->warning('schedule.skipped', [
                'sequence_email_id' => $email->getIdValue(),
                'contact_id'        => $contact->getIdValue(),
                'reason'            => 'missing_subject_or_content',
            ]);
            $this->metrics->recordDelivery('primary', 'skipped', 0.0);
            return;
        }

        $request = new SendEmailRequest(
            sequenceEmailId: $email->getIdValue(),
            contactId:       $contact->getIdValue(),
            toEmail:         $contact->getEmail(),
            subject:         $email->getSubject(),
            content:         $email->getContent(),
            senderEmail:     $sequence->getSenderEmail(),
            senderName:      $sequence->getSenderName(),
            replyTo:         $sequence->getReplyToEmail(),
        );

        // Let's check - maybe it's already been sent (retry after DB crash)
        $existing = $this->connection->fetchOne(
            'SELECT provider_message_id FROM sequence_email_sent_log
     WHERE sequence_email_id = :eid AND contact_id = :cid',
            ['eid' => $email->getIdValue(), 'cid' => $contact->getIdValue()],
        );

        if ($existing !== false) {
            $this->logger->info('schedule.already_sent_skip', [
                'sequence_email_id'  => $email->getIdValue(),
                'contact_id'         => $contact->getIdValue(),
                'provider_message_id'=> $existing,
            ]);
            return;
        }

        $providerMessageId = $this->provider->send($request);

        $this->transaction->run(function () use ($email, $contact, $sequence, $providerMessageId): void {
            $this->connection->insert('sequence_email_sent_log', [
                'sequence_email_id'  => $email->getIdValue(),
                'contact_id'         => $contact->getIdValue(),
                'provider_message_id'=> $providerMessageId,
                'to_email'           => $contact->getEmail(),
            ]);

            // Promoting current_step_id to enrollment
            $this->connection->executeStatement(
                "UPDATE sequence_contacts
                 SET current_step_id = :step,
                     updated_at      = NOW()
                 WHERE sequence_id = :seq
                   AND contact_id  = :contact
                   AND status      = 'active'",
                [
                    'step'    => $email->getStep()->getIdValue(),
                    'seq'     => $sequence->getIdValue(),
                    'contact' => $contact->getIdValue(),
                ],
            );

            $this->outbox->append(new SequenceEmailSent(
                sequenceEmailId:   $email->getIdValue(),
                contactId:         $contact->getIdValue(),
                providerMessageId: $providerMessageId,
                toEmail:           $contact->getEmail(),
        ));
        });

        $this->logger->info('schedule.sent', [
            'provider_message_id' => $providerMessageId,
            'contact_id'          => $contact->getIdValue(),
            'sequence_email_id'   => $email->getIdValue(),
        ]);
    }
}

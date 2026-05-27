<?php

namespace App\Infrastructure\Message\Handler;

use App\Domain\Port\DeliveryScheduler;
use App\Domain\Port\SchedulingDataQuery;
use App\Infrastructure\Logging\CorrelationContext;
use App\Infrastructure\Message\RescheduleDeliveryMessage;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class RescheduleDeliveryMessageHandler
{
    public function __construct(
        private readonly SchedulingDataQuery $data,
        private readonly DeliveryScheduler   $scheduler,
        private readonly LoggerInterface     $logger,
    ) {}

    /**
     * Soft bounce retry: load emails step by step, check the contact, and reschedule.
     * DelayPolicy::nextSendAt() calculates the time from now() — the contact will receive a delay
     * relative to the retry time, not the original sending time.
     */
    public function __invoke(RescheduleDeliveryMessage $message): void
    {
        $email   = $this->data->findEmailByStep($message->stepId);
        $contact = $this->data->findContact($message->contactId);

        if ($email === null || $contact === null || $contact->isUnsubscribed()) {
            $this->logger->info('reschedule.skipped', [
                'step_id'    => $message->stepId,
                'contact_id' => $message->contactId,
                'reason'     => $email === null   ? 'email_not_found'
                    : ($contact === null ? 'contact_not_found'
                        : 'unsubscribed'),
            ]);
            return;
        }
        CorrelationContext::enrich([
            'sequenceId' => $email->getSequence()->getIdValue(),
            'contactId'  => $contact->getIdValue(),
            'provider'   => 'primary',
        ]);

        $this->scheduler->schedule($email, $contact);

        $this->logger->info('reschedule.queued', [
            'step_id'           => $message->stepId,
            'contact_id'        => $message->contactId,
            'sequence_email_id' => $email->getIdValue(),
        ]);
    }
}

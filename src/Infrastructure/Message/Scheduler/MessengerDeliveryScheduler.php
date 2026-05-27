<?php

namespace App\Infrastructure\Message\Scheduler;

use App\Domain\Entity\Contact;
use App\Domain\Entity\SequenceEmail;
use App\Domain\Port\DeliveryScheduler;
use App\Infrastructure\Message\CancelDeliveryMessage;
use App\Infrastructure\Message\RescheduleDeliveryMessage;
use App\Infrastructure\Message\ScheduleDeliveryMessage;
use App\Infrastructure\Message\UnsubscribeContactMessage;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;

final class MessengerDeliveryScheduler implements DeliveryScheduler
{
    public function __construct(
        private readonly MessageBusInterface $bus,
        private readonly LoggerInterface     $logger,
    ) {}

    /**
     * Initially queues the message.
     * DelayPolicy::nextSendAt() calculates the sending time.
     * Messenger delays delivery using DelayStamp.
     */
    public function schedule(SequenceEmail $email, Contact $contact): void
    {
        $now    = new \DateTimeImmutable();
        $sendAt = $email->getStep()
            ->getDelayPolicy()
            ->nextSendAt($now);

        $delayMs = (int) (($sendAt->getTimestamp() - $now->getTimestamp()) * 1000);

        if ($delayMs < 0) {
            // DelayPolicy returned a time in the past — sendingDays blocked all 7 days
            // or the configuration is incorrect. Log and send immediately,
            // to avoid losing the contact from the chain, but with a clear signal.
            $this->logger->warning('scheduler.delay_in_past', [
                'sequence_email_id' => $email->getIdValue(),
                'contact_id'        => $contact->getIdValue(),
                'send_at'           => $sendAt->format(\DateTimeInterface::ATOM),
                'delay_ms'          => $delayMs,
            ]);

            $delayMs = 0;
        }

        $stamps = $delayMs > 0
            ? [new \Symfony\Component\Messenger\Stamp\DelayStamp($delayMs)]
            : [];

        $this->bus->dispatch(
            new ScheduleDeliveryMessage(
                sequenceEmailId: $email->getIdValue(),
                contactId:       $contact->getIdValue(),
            ),
            $stamps,
        );
    }
    /**
     * Soft bounce — a retry attempt after a fixed interval.
     * The specific delay is specified in the RabbitMQ transport configuration,
     * not in the domain logic.
     */
    public function reschedule(int $stepId, int $contactId): void
    {
        $this->bus->dispatch(
            new RescheduleDeliveryMessage($stepId, $contactId),
        );
    }

    /**
     * Hard bounce / unsubscribe — the contact is removed from the sequence.
     * Updates sequence_contacts.status = 'unsubscribed' | 'bounced'.
     */
    public function unsubscribe(int $contactId, int $sequenceId): void
    {
        $this->bus->dispatch(
            new UnsubscribeContactMessage($contactId, $sequenceId),
        );
    }

    public function cancel(int $stepId, int $contactId): void
    {
        $this->bus->dispatch(
            new CancelDeliveryMessage($stepId, $contactId),
        );
    }
}

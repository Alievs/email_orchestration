<?php

namespace App\Infrastructure\Message\Middleware;

use App\Domain\Port\SchedulingDataQuery;
use App\Domain\Port\SendEmailRequest;
use App\Infrastructure\Message\ScheduleDeliveryMessage;
use App\Infrastructure\Message\Stamp\SendEmailRequestStamp;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

final class SendEmailRequestMiddleware extends ConsumerOnlyMiddleware
{
    public function __construct(
        private readonly SchedulingDataQuery $data,
    ) {}

    protected function handleConsumed(Envelope $envelope, StackInterface $stack): Envelope
    {
        $message = $envelope->getMessage();

        if ($message instanceof ScheduleDeliveryMessage
            && $envelope->last(SendEmailRequestStamp::class) === null
        ) {
            $email   = $this->data->findEmailById($message->sequenceEmailId);
            $contact = $this->data->findContact($message->contactId);

            if ($email !== null && $contact !== null && !$contact->isUnsubscribed()) {
                $sequence = $email->getSequence();

                $envelope = $envelope->with(new SendEmailRequestStamp(
                    new SendEmailRequest(
                        sequenceEmailId: $email->getIdValue(),
                        contactId:       $contact->getIdValue(),
                        toEmail:         $contact->getEmail(),
                        subject:         $email->getSubject(),
                        content:         $email->getContent(),
                        senderEmail:     $sequence->getSenderEmail(),
                        senderName:      $sequence->getSenderName(),
                        replyTo:         $sequence->getReplyToEmail(),
                    )
                ));
            }
        }

        return $stack->next()->handle($envelope, $stack);
    }
}

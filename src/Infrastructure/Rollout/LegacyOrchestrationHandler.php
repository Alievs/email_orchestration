<?php

namespace App\Infrastructure\Rollout;

use App\Domain\Port\DeliveryScheduler;
use App\Domain\Port\SchedulingDataQuery;
use App\Infrastructure\Message\SendSequenceEmailMessage;

final class LegacyOrchestrationHandler
{
    public function __construct(
        private readonly SchedulingDataQuery $data,
        private readonly DeliveryScheduler   $scheduler,
    ) {}

    public function handle(SendSequenceEmailMessage $message): void
    {
        $email   = $this->data->findEmailById($message->sequenceEmailId);
        $contact = $this->data->findContact($message->contactId);

        if ($email === null || $contact === null || $contact->isUnsubscribed()) {
            return;
        }

        $this->scheduler->schedule($email, $contact);
    }
}

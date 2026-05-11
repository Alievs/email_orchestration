<?php

namespace App\Infrastructure\Message\Handler;

use Doctrine\DBAL\Connection;
use App\Infrastructure\Message\CancelDeliveryMessage;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class CancelDeliveryMessageHandler
{
    public function __construct(
        private readonly Connection       $connection,
        private readonly LoggerInterface  $logger,
    ) {}

    /**
     * Cancel semantically = mark the enrollment as paused.
     * It's impossible to physically delete a message from RabbitMQ—ScheduleDeliveryMessageHandler
     * will automatically check the contact's status at the time of processing and skip delivery.
     *
     * Therefore, here we only have: status → paused, we log.
     */
    public function __invoke(CancelDeliveryMessage $message): void
    {
        $affected = $this->connection->executeStatement(
            "UPDATE sequence_contacts
             SET status     = 'paused',
                 updated_at = NOW()
             WHERE current_step_id = :step
               AND contact_id      = :contact
               AND status          = 'active'",
            [
                'step'    => $message->stepId,
                'contact' => $message->contactId,
            ],
        );

        $this->logger->info('cancel.processed', [
            'step_id'    => $message->stepId,
            'contact_id' => $message->contactId,
            'affected'   => $affected,
        ]);
    }
}

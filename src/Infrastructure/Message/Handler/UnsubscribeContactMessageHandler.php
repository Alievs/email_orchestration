<?php

namespace App\Infrastructure\Message\Handler;

use Doctrine\DBAL\Connection;
use App\Infrastructure\Repository\ContactRepository;
use App\Infrastructure\Message\UnsubscribeContactMessage;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class UnsubscribeContactMessageHandler
{
    public function __construct(
        private readonly ContactRepository $contacts,
        private readonly Connection        $connection,
        private readonly LoggerInterface   $logger,
    ) {}

    public function __invoke(UnsubscribeContactMessage $message): void
    {
        // Global unsubscribe of a contact
        $this->contacts->markGloballyUnsubscribed($message->contactId);

        // Enrollment in a specific sequence → unsubscribed
        $this->connection->executeStatement(
            "UPDATE sequence_contacts
             SET status     = 'unsubscribed',
                 updated_at = NOW()
             WHERE sequence_id = :seq
               AND contact_id  = :contact
               AND status NOT IN ('unsubscribed', 'completed')",
            [
                'seq'     => $message->sequenceId,
                'contact' => $message->contactId,
            ],
        );

        $this->logger->info('unsubscribe.processed', [
            'contact_id'  => $message->contactId,
            'sequence_id' => $message->sequenceId,
        ]);
    }
}

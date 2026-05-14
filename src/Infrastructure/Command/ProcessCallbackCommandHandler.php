<?php

namespace App\Infrastructure\Command;

use App\Domain\Port\CallbackHandler;
use Psr\Log\LoggerInterface;

final class ProcessCallbackCommandHandler
{
    public function __construct(
        private readonly CallbackHandler  $handler,
        private readonly LoggerInterface  $logger,
    ) {}

    public function __invoke(ProcessCallbackCommand $command): void
    {
        if ($command->providerMessageId === null) {
            $this->logger->warning('callback.handler.missing_provider_message_id', [
                'callback_type' => $command->callbackType,
                'provider'      => $command->provider,
            ]);
            return;
        }

        // contactId comes in the payload.
        $contactId = (int) ($command->payload['event-data']['recipient-domain']
            ?? $command->payload['contact_id']
            ?? 0);

        match ($command->callbackType) {
            'open'         => $this->handler->onOpen($command->providerMessageId, $contactId),
            'click'        => $this->handler->onClick(
                $command->providerMessageId,
                $contactId,
                $command->payload['event-data']['url'] ?? ''
            ),
            'bounce_soft'  => $this->handler->onBounceSoft($command->providerMessageId, $contactId),
            'bounce_hard'  => $this->handler->onBounceHard($command->providerMessageId, $contactId),
            'unsubscribe'  => $this->handler->onUnsubscribe($command->providerMessageId, $contactId),
            default        => $this->logger->warning('callback.handler.unknown_type', [
                'callback_type' => $command->callbackType,
            ]),
        };
    }
}

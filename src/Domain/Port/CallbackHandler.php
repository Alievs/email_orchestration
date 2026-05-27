<?php

namespace App\Domain\Port;

interface CallbackHandler
{
    public function onOpen(string $providerMessageId, int $contactId): void;

    public function onClick(
        string $providerMessageId,
        int $contactId,
        string $url
    ): void;

    public function onBounceSoft(
        string $providerMessageId,
        int $contactId
    ): void;

    public function onBounceHard(
        string $providerMessageId,
        int $contactId
    ): void;

    public function onUnsubscribe(
        string $providerMessageId,
        int $contactId
    ): void;
}

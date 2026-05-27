<?php

namespace App\Infrastructure\Command;

final class ProcessCallbackCommand
{
    public function __construct(
        public readonly ?string $providerMessageId,
        public readonly string  $callbackType,
        public readonly string  $provider,
        public readonly array   $payload,
    ) {}
}

<?php

namespace App\Infrastructure\Command;

use Symfony\Component\Messenger\MessageBusInterface;

final class SymfonyCommandBus implements CommandBus
{
    public function __construct(
        private readonly MessageBusInterface $bus,
    ) {}

    public function dispatch(object $command): void
    {
        $this->bus->dispatch($command);
    }
}

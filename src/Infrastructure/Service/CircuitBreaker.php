<?php

namespace App\Infrastructure\Service;

interface CircuitBreaker
{
    public function open(string $provider): void;

    public function close(string $provider): void;

    public function isOpen(string $provider): bool;
}

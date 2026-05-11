<?php

namespace App\Infrastructure\Service;

interface AlertService
{
    public function warning(string $event, array $context = []): void;

    public function critical(string $event, array $context = []): void;
}

<?php

namespace App\Infrastructure\Command;

interface CommandBus
{
    public function dispatch(object $command): void;
}

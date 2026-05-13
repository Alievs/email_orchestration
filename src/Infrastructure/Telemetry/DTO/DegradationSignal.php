<?php

namespace App\Infrastructure\Telemetry\DTO;

final class DegradationSignal
{
    public function __construct(
        public readonly string $name,
        public readonly float  $value,
    ) {}
}

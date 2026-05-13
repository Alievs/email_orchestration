<?php

namespace App\Infrastructure\Telemetry;

use App\Infrastructure\Telemetry\DTO\DegradationSignal;

final class DegradationReport
{
    public function __construct(
        public readonly string $provider,
        /** @var DegradationSignal[] */
        public readonly array  $signals,
        public readonly bool   $isDegraded,
    ) {}

    public function signalNames(): array
    {
        return array_map(fn(DegradationSignal $s) => $s->name, $this->signals);
    }
}

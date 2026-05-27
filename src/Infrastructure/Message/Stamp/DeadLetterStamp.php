<?php

namespace App\Infrastructure\Message\Stamp;

use Symfony\Component\Messenger\Stamp\StampInterface;

final class DeadLetterStamp implements StampInterface
{
    public function __construct(
        public readonly string             $primaryError,
        public readonly string             $primaryClass,
        public readonly ?string            $secondaryError,
        public readonly \DateTimeImmutable $occurredAt,
    ) {}
}

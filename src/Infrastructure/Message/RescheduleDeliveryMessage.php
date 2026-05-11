<?php

namespace App\Infrastructure\Message;

final class RescheduleDeliveryMessage
{
    public function __construct(
        public readonly int $stepId,
        public readonly int $contactId,
    ) {}
}

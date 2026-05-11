<?php

namespace App\Infrastructure\Message;

final class ScheduleDeliveryMessage
{
    public function __construct(
        public readonly int $sequenceEmailId,
        public readonly int $contactId,
    ) {}
}

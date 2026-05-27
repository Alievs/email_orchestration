<?php

namespace App\Infrastructure\Message;

use App\Infrastructure\Message\Contract\HasContactId;

final class ScheduleDeliveryMessage implements HasContactId
{
    public function __construct(
        public readonly int $sequenceEmailId,
        public readonly int $contactId,
    ) {}

    public function getContactId(): int
    {
        return $this->contactId;
    }
}

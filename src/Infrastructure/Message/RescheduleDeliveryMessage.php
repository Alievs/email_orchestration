<?php

namespace App\Infrastructure\Message;

use App\Infrastructure\Message\Contract\HasContactId;

final class RescheduleDeliveryMessage implements HasContactId
{
    public function __construct(
        public readonly int $stepId,
        public readonly int $contactId,
    ) {}

    public function getContactId(): int
    {
        return $this->contactId;
    }
}

<?php

namespace App\Infrastructure\Message;

use App\Infrastructure\Message\Contract\HasContactId;

final class UnsubscribeContactMessage implements HasContactId
{
    public function __construct(
        public readonly int $contactId,
        public readonly int $sequenceId,
    ) {}

    public function getContactId(): int
    {
        return $this->contactId;
    }
}

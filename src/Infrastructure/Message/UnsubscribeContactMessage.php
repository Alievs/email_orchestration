<?php

namespace App\Infrastructure\Message;

final class UnsubscribeContactMessage
{
    public function __construct(
        public readonly int $contactId,
        public readonly int $sequenceId,
    ) {}
}

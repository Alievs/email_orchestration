<?php

namespace App\Infrastructure\Message;

final class SendSequenceEmailMessage
{
    public function __construct(
        public readonly int  $sequenceId,
        public readonly int  $contactId,
        public readonly int  $sequenceEmailId,
        public readonly ?int $groupId = null,
    ) {}
}

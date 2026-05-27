<?php

namespace App\Infrastructure\Message\Stamp;

use Symfony\Component\Messenger\Stamp\StampInterface;

final class SkippedStamp implements StampInterface
{
    public function __construct(
        public readonly string $reason, // unsubscribed|email_not_found|contact_not_found
    ) {}
}

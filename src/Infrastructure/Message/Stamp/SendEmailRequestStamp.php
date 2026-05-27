<?php

namespace App\Infrastructure\Message\Stamp;

use App\Domain\Port\SendEmailRequest;
use Symfony\Component\Messenger\Stamp\StampInterface;

final class SendEmailRequestStamp implements StampInterface
{
    public function __construct(
        public readonly SendEmailRequest $request,
    ) {}
}

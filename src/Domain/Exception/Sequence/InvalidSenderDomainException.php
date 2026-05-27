<?php

namespace App\Domain\Exception\Sequence;

final class InvalidSenderDomainException extends \DomainException
{
    public function __construct(string $domain)
    {
        parent::__construct(sprintf('Invalid sender domain: "%s"', $domain));
    }
}

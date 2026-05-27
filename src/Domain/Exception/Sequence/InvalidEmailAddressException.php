<?php

namespace App\Domain\Exception\Sequence;

final class InvalidEmailAddressException extends \DomainException
{
    public function __construct(string $email)
    {
        parent::__construct(sprintf('Invalid email address: "%s"', $email));
    }
}

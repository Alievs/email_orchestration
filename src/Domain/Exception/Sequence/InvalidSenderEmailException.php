<?php

namespace App\Domain\Exception\Sequence;

class InvalidSenderEmailException extends \InvalidArgumentException
{
    public function __construct(
        string $message = 'generic.exception.invalid.sender.email',
        int $code = 400,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}

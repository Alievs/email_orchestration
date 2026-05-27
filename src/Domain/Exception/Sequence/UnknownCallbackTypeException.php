<?php

namespace App\Domain\Exception\Sequence;

final class UnknownCallbackTypeException extends \DomainException
{
    public function __construct(
        string $message = 'generic.exception.sequence.unknown.callback',
        int $code = 400,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}

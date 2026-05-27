<?php

namespace App\Domain\Exception\Sequence;

final class CannotModifyArchivedSequenceException extends \DomainException
{
    public function __construct(
        string $message = 'generic.exception.sequence.archived.cannot_modified',
        int $code = 400,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}

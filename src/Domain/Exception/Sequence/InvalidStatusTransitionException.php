<?php

namespace App\Domain\Exception\Sequence;

final class InvalidStatusTransitionException extends \DomainException
{
    public function __construct(
        string $from,
        string $to,
        ?\Throwable $previous = null
    ) {
        parent::__construct(
            sprintf('Cannot transition sequence status from "%s" to "%s".', $from, $to),
            0,
            $previous
        );
    }
}
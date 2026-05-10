<?php

namespace App\Domain\Exception\Sequence;

final class InvalidSequenceStatusException extends \InvalidArgumentException
{
    public function __construct(string $givenStatus, ?\Throwable $previous = null)
    {
        parent::__construct(
            sprintf(
                'Invalid sequence status "%s". Allowed statuses: draft, active, paused, archived.',
                $givenStatus
            ),
            0,
            $previous
        );
    }
}
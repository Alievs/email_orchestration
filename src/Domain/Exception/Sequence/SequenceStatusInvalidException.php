<?php

namespace App\Domain\Exception\Sequence;


class SequenceStatusInvalidException extends \Exception
{
    /**
     * SequenceStatusInvalidException constructor.
     *
     * @param string          $message
     * @param int             $code
     * @param \Exception|null $previous
     */
    public function __construct(
        string $message = 'generic.exception.sequence.status.not_exists',
        int $code = 400,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}

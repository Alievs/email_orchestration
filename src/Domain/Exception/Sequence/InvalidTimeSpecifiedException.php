<?php

namespace App\Domain\Exception\Sequence;

use Exception;

class InvalidTimeSpecifiedException extends Exception
{
    /**
     * InvalidTimeSpecifiedException constructor.
     * @param string $message
     * @param int $code
     * @param Exception|null $previous
     */
    public function __construct(
        string $message = 'generic.exception.sequence.sending_hour.not_exists',
        int $code = 400,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}

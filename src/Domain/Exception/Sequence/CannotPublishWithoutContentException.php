<?php

namespace App\Domain\Exception\Sequence;

use Exception;
use Throwable;

class CannotPublishWithoutContentException extends Exception
{
    /**
     * CannotPublishWithoutContentException constructor.
     *
     * @param string          $message
     * @param int             $code
     * @param Throwable|null $previous
     */
    public function __construct(
        string     $message = 'generic.exception.sequence.empty.content',
        int $code = 400,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}


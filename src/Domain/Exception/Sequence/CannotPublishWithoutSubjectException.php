<?php

namespace App\Domain\Exception\Sequence;

use Exception;
use Throwable;

class CannotPublishWithoutSubjectException extends Exception
{
    /**
     * CannotPublishWithoutSubjectException constructor.
     *
     * @param string          $message
     * @param int             $code
     * @param Throwable|null $previous
     */
    public function __construct(
        string     $message = 'generic.exception.sequence.empty.subject',
        int $code = 400,
        ?Throwable $previous = null
    ) {
        parent::__construct($message, $code, $previous);
    }
}


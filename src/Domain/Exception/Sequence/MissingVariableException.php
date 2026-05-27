<?php

namespace App\Domain\Exception\Sequence;

final class MissingVariableException extends \DomainException
{
    public function __construct(string $variable)
    {
        parent::__construct(sprintf('Missing template variable: "%s"', $variable));
    }
}

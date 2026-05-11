<?php

namespace App\Infrastructure\Exception;

final class DatabaseException extends \RuntimeException
{
    public static function fromDbal(\Throwable $e): self
    {
        return new self(
            sprintf('Database error: %s', $e->getMessage()),
            (int) $e->getCode(),
            $e,
        );
    }
}

<?php

namespace App\Domain\ValueObject\Sequence;

use App\Domain\Exception\Sequence\SequenceStatusInvalidException;

enum Status: string
{
    case DRAFT     = 'draft';
    case PUBLISHED = 'published';

    public static function fromString(string $value): self
    {
        $type = self::tryFrom($value);

        if ($type === null) {
            throw new SequenceStatusInvalidException($value);
        }

        return $type;
    }
    public function getValue(): string
    {
        return $this->value;
    }
}

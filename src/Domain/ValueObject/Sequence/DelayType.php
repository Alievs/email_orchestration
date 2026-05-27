<?php

namespace App\Domain\ValueObject\Sequence;

use App\Domain\Exception\Sequence\SequenceDelayTypeInvalidException;

enum DelayType: string
{
    case DAY  = 'day';
    case HOUR = 'hour';

    public static function fromString(string $value): self
    {
        $type = self::tryFrom($value);

        if ($type === null) {
            throw new SequenceDelayTypeInvalidException($value);
        }

        return $type;
    }
    public function getValue(): string
    {
        return $this->value;
    }
}

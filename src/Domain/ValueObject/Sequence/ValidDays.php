<?php

namespace App\Domain\ValueObject\Sequence;

use App\Domain\Exception\Sequence\SequenceValidDaysInvalidException;

enum ValidDays: int
{
    case MONDAY    = 1;
    case TUESDAY   = 2;
    case WEDNESDAY = 3;
    case THURSDAY  = 4;
    case FRIDAY    = 5;
    case SATURDAY  = 6;
    case SUNDAY    = 7;

    public static function isValid(array $value): bool
    {
        if (empty($value)) {
            return true;
        }

        if (count($value) !== count(array_unique($value))) {
            return false;
        }

        foreach ($value as $val) {
            if (self::tryFrom($val) === null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Creates an array of enum cases from an array of int values.
     * Replaces new ValidDays([1,2,3]) from the old code.
     */
    public static function fromArray(array $values): array
    {
        if (!self::isValid($values)) {
            throw new SequenceValidDaysInvalidException();
        }

        return array_map(
            fn(int $v) => self::from($v),
            $values
        );
    }

    /**
     * We save getValue(), which returns an int array —
     * This is exactly how it was used in DelayPolicy::shiftToValidDay()
     * and in getSendingDays() of SequenceEmail.
     */
    public static function toIntArray(array $cases): array
    {
        return array_map(fn(self $case) => $case->value, $cases);
    }
}

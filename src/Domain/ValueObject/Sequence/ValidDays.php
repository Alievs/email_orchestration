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
            return false;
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
     * int[] → ValidDays[].
     * An empty array is prohibited – pass null to DelayPolicy if there are no days.
     *
     * @param  int[]       $values
     * @return ValidDays[]
     * @throws SequenceValidDaysInvalidException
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
     * ValidDays[]|null → int[].
     * null = no limit → [].
     *
     * @param  ValidDays[]|null $cases
     * @return int[]
     */
    public static function toIntArray(?array $cases): array
    {
        if ($cases === null) {
            return [];
        }

        return array_map(fn(self $case) => $case->value, $cases);
    }

    /**
     * Checks whether the ISO day is on the allowed list.
     * null = no restrictions = any day is allowed.
     *
     * @param ValidDays[]|null $cases
     */
    public static function contains(?array $cases, int $isoWeekday): bool
    {
        if ($cases === null) {
            return true; // null = no limit = any day is valid
        }

        foreach ($cases as $case) {
            if ($case->value === $isoWeekday) {
                return true;
            }
        }

        return false;
    }
}

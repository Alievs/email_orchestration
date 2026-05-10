<?php

namespace App\Domain\ValueObject;

use App\Domain\Exception\ValueObject\DateInvalidException;
use DateMalformedStringException;

class CreatedAt
{
    protected string $value;

    /**
     * CreatedAt constructor.
     *
     * @param string $value
     *
     * @throws DateInvalidException|DateMalformedStringException
     */
    public function __construct(string $value)
    {
        if (!self::isValid($value)) {
            throw new DateInvalidException();
        }

        $this->value = new \DateTime($value);
    }

    /**
     * @param $value
     *
     * @return bool
     *
     * @throws \Exception
     */
    public static function isValid($value): bool
    {
        $d = new \DateTime($value);

        return $d->format('Y-m-d H:i:s') === $value;
    }

    /**
     * @return string
     */
    public function getFormatted(): string
    {
        return $this->value->format('Y-m-d H:i:s');
    }

    /**
     * @return string
     */
    public function __toString(): string
    {
        return $this->value->format('Y-m-d H:i:s');
    }
}

<?php

namespace App\Domain\ValueObject\Sequence;

use App\Domain\Exception\Sequence\InvalidTimeSpecifiedException;

final class SendingHour
{
    /**
     * @var string
     */
    protected $value;

    /**
     * SendingHour constructor.
     * @param string $value
     * @throws InvalidTimeSpecifiedException
     */
    public function __construct(string $value)
    {
        if (!self::isValid($value)) {
            throw new InvalidTimeSpecifiedException();
        }

        $this->value = $value;
    }

    /**
     * @return string
     */
    public function getValue(): string
    {
        return $this->value;
    }

    public static function isValid(string $value): bool
    {

        $time = explode(':', $value);
        if (count($time) > 1){
            $hour = (int)$time[0];
            $min = (int)$time[1];
            if (!in_array($min, range(0,59), true) || !in_array($hour, range(0,23), true)) {
                return false;
            }
        } else{
            $hour = (int)$time[0];
            if ( !in_array($hour, range(0,23), true)){
                return false;
            }
        }


        return true;
    }
}

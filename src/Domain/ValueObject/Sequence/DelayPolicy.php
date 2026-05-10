<?php

namespace App\Domain\ValueObject\Sequence;

use App\Domain\Exception\Sequence\InvalidTimeSpecifiedException;
use App\Domain\Exception\Sequence\SequenceDelayTypeInvalidException;
use App\Domain\Exception\Sequence\SequenceValidDaysInvalidException;

final class DelayPolicy
{
    private DelayType $delayType;
    private ?SendingHour $sendingHour;
    private ?ValidDays $sendingDays;

    /**
     * @throws SequenceDelayTypeInvalidException
     * @throws SequenceValidDaysInvalidException
     * @throws InvalidTimeSpecifiedException
     */
    public function __construct(
        private readonly int $delayValue,
        string $delayType,
        ?string $sendingHour = null,
        ?array $sendingDays  = null,
    ) {
        $this->delayType = DelayType::fromString($delayType);
        $this->sendingHour = $sendingHour !== null ? new SendingHour($sendingHour) : null;
        $this->sendingDays = $sendingDays !== null
            ? ValidDays::fromArray($sendingDays)
            : null;
    }

    /**
     * The only place in the system where the next dispatch time is calculated.
     * Previously, this logic was scattered across workers and teams.
     */
    public function nextSendAt(\DateTimeImmutable $from): \DateTimeImmutable
    {
        $next = match ($this->delayType->getValue()) {
            'day'  => $from->modify("+{$this->delayValue} days"),
            'hour' => $from->modify("+{$this->delayValue} hours"),
            default => throw new \LogicException(
                "Unknown delay type: {$this->delayType->getValue()}"
            ),
        };

        if ($this->sendingHour !== null) {
            [$h, $m] = explode(':', $this->sendingHour->getValue());
            $next = $next->setTime((int) $h, (int) $m);
        }

        if ($this->sendingDays !== null) {
            $next = $this->shiftToValidDay($next);
        }

        return $next;
    }

    /**
     * Shifts the date forward to the nearest valid day of the week.
     * ISO: 1=Mon, 7=Sun.
     */
    private function shiftToValidDay(\DateTimeImmutable $dt): \DateTimeImmutable
    {
        $validInts = ValidDays::toIntArray($this->sendingDays);
        $safety    = 0;

        while (!in_array((int) $dt->format('N'), $validInts, true)) {
            $dt = $dt->modify('+1 day');
            if (++$safety > 7) {
                break; // All 7 days are blocked - we return it as is
            }
        }

        return $dt;
    }

    public function getDelayValue(): int           { return $this->delayValue; }
    public function getDelayType(): DelayType      { return $this->delayType; }
    public function getSendingHour(): ?SendingHour { return $this->sendingHour; }
    public function getSendingDays(): ?array
    {
        return $this->sendingDays !== null
            ? ValidDays::toIntArray($this->sendingDays)
            : null;
    }

    public function equals(self $other): bool
    {
        return $this->delayValue               === $other->delayValue
            && $this->delayType->getValue()    === $other->delayType->getValue()
            && $this->sendingHour?->getValue() === $other->sendingHour?->getValue()
            && ValidDays::toIntArray($this->sendingDays) === ValidDays::toIntArray($other->sendingDays);
    }
}

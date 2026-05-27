<?php

namespace App\Domain\ValueObject\Sequence;

use App\Domain\Exception\Sequence\InvalidSequenceStatusException;
use App\Domain\Exception\Sequence\InvalidStatusTransitionException;

final class SequenceStatus
{
    public const DRAFT    = 'draft';
    public const ACTIVE   = 'active';
    public const PAUSED   = 'paused';
    public const ARCHIVED = 'archived';

    /**
     * The only place where transition rules live.
     * Add a new status = add a line here.
     */
    private const TRANSITIONS = [
        self::DRAFT    => [self::ACTIVE, self::ARCHIVED],
        self::ACTIVE   => [self::PAUSED, self::ARCHIVED],
        self::PAUSED   => [self::ACTIVE, self::ARCHIVED],
        self::ARCHIVED => [],  // терминальное — выхода нет
    ];

    public function __construct(
        private readonly string $value
    ) {
        if (!array_key_exists($value, self::TRANSITIONS)) {
            throw new InvalidSequenceStatusException($value);
        }
    }

    public function transitionTo(string $next): self
    {
        if (!in_array($next, self::TRANSITIONS[$this->value], true)) {
            throw new InvalidStatusTransitionException(
                sprintf('Cannot transition %s → %s', $this->value, $next)
            );
        }

        return new self($next);
    }

    public function is(string $status): bool { return $this->value === $status; }
    public function getValue(): string        { return $this->value; }
    public function isTerminal(): bool        { return $this->value === self::ARCHIVED; }
    public function isActive(): bool          { return $this->value === self::ACTIVE; }
    public function isDraft(): bool           { return $this->value === self::DRAFT; }
}

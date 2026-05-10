<?php

namespace App\Domain\Entity\Entity;

class DomainEntityId implements DomainEntityIdInterface
{
    /**
     * @var int
     */
    private $value;

    /**
     * EntityId constructor.
     *
     * @param int $value
     */
    public function __construct(int $value = null)
    {
        $this->value = $value;
    }

    /**
     * @return int
     */
    public function getValue(): ?int
    {
        return $this->value;
    }

    public function resetId(): void
    {
        $this->value = null;
    }
}

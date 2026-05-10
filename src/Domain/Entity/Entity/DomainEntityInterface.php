<?php

namespace App\Domain\Entity\Entity;

interface DomainEntityInterface
{
    /**
     * @return DomainEntityIdInterface
     */
    public function getId(): ?DomainEntityIdInterface;

    /**
     * @return array
     */
    public function toArray(): array;

    /**
     * @return array
     */
    public function getAttributes(): array;

    /**
     * @return DomainEntityInterface
     */
    public function duplicate(): self;

    /**
     * @param self $other
     *
     * @return bool
     */
    public function equals(DomainEntityInterface $other): bool;
}

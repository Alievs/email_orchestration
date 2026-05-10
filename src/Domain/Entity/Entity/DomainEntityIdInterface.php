<?php

namespace App\Domain\Entity\Entity;

interface DomainEntityIdInterface
{
    /**
     * @return int|null
     */
    public function getValue(): ?int;
}

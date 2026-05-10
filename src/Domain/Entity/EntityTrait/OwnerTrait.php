<?php

namespace App\Domain\Entity\EntityTrait;

use App\Domain\Entity\Entity\DomainEntityIdInterface;
use App\Domain\Entity\User;

trait OwnerTrait
{
    /**
     * @var User
     */
    protected $owner;

    /**
     * @return User|null
     */
    public function getOwner(): ?User
    {
        return $this->owner;
    }

    /**
     * @param User $owner
     */
    public function addOwner(User $owner): void
    {
        $this->owner = $owner;
    }

    /**
     * @return DomainEntityIdInterface|null
     */
    public function getOwnerId(): ?DomainEntityIdInterface
    {
        if (null === $this->owner) {
            return null;
        }

        return $this->owner->getId();
    }

    /**
     * @return int|null
     */
    public function getOwnerIdValue(): ?int
    {
        if (null === $this->owner) {
            return null;
        }

        return $this->owner->getIdValue();
    }

    /**
     * @return int|null
     */
    public function getOwnerGroupIdValue(): ?int
    {
        if (null === $this->owner) {
            return null;
        }

        return $this->owner->getGroupId();
    }

    /**
     * @return string|null
     */
    public function getOwnedBy(): ?string
    {
        if (null === $this->owner) {
            return null;
        }

        return $this->owner->getName();
    }
}

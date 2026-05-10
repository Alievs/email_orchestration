<?php

namespace App\Domain\Entity\EntityTrait;

use App\Domain\Entity\Entity\DomainEntityIdInterface;
use App\Domain\Entity\User;

trait UserTrait
{
    /**
     * @var User
     */
    protected $user;

    /**
     * @return User|null
     */
    public function getUser(): ?User
    {
        return $this->user;
    }

    /**
     * @param User $user
     */
    public function addUser(User $user): void
    {
        $this->user = $user;
    }

    /**
     * @return int|null
     */
    public function getUserId(): ?int
    {
        return $this->userId;
    }

    /**
     * @return int|null
     */
    public function getUserIdValue(): ?int
    {
        if (null === $this->user) {
            return null;
        }

        return $this->user->getIdValue();
    }

    /**
     * @return int|null
     */
    public function getGroupIdValue(): ?int
    {
        if (null === $this->user) {
            return null;
        }

        return $this->user->getGroupId();
    }

    /**
     * @return string|null
     */
    public function getCreatedBy(): ?string
    {
        if (null === $this->user) {
            return null;
        }

        return $this->user->getName();
    }
}

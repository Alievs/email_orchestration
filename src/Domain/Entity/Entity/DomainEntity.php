<?php

namespace App\Domain\Entity\Entity;

abstract class DomainEntity implements DomainEntityInterface
{
    /**
     * @var DomainEntityIdInterface|null
     */
    protected $id;

    /**
     * BaseEntity constructor.
     *
     * @param int $id
     */
    public function __construct(int $id = null)
    {
        $this->id = new DomainEntityId($id);
    }

    /**
     * @return DomainEntityIdInterface
     */
    public function getId(): ?DomainEntityIdInterface
    {
        return $this->id;
    }

    /**
     * @return int|null
     */
    public function getIdValue(): ?int
    {
        if (null === $this->id) {
            return null;
        }

        return $this->id->getValue();
    }

    /**
     * @return array
     */
    public function toArray(): array
    {
        $objVars = get_object_vars($this);
        $objVars['id'] = (null !== $this->getId()) ? $this->getId()->getValue() : null;

        return $objVars;
    }

    /**
     * @return array
     */
    public function getAttributes(): array
    {
        return array_keys(get_object_vars($this));
    }

    /**
     * @return DomainEntityInterface
     */
    public function duplicate(): DomainEntityInterface
    {
        return clone $this;
    }

    /**
     * @param DomainEntityInterface $entity
     *
     * @return bool
     */
    public function equals(DomainEntityInterface $entity): bool
    {
        if (null !== $entity->getId()->getValue() && null !== $this->getId()->getValue()) {
            return $entity->getId()->getValue() === $this->getId()->getValue();
        }

        return false;
    }

    /**
     * @return bool
     */
    public function isNew(): bool
    {
        return null === $this->getIdValue();
    }
}

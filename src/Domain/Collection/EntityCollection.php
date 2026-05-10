<?php

namespace App\Domain\Collection;

use App\Domain\Entity\Entity\DomainEntityInterface;

class EntityCollection extends \ArrayObject
{
    /**
     * @var string
     */
    protected $entityClass;

    /**
     * @param string $entityClass
     */
    public function __construct(string $entityClass)
    {
        $this->entityClass = $entityClass;
        parent::__construct();
    }

    /**
     * @return string
     */
    public function getEntityClass(): string
    {
        return $this->entityClass;
    }

    /**
     * @param DomainEntityInterface $entity
     *
     * @throws \Exception
     */
    private function checkInstance(DomainEntityInterface $entity): void
    {
        if (!(is_a($entity, $this->entityClass))) {
            throw new \Exception(
                'EntityCollection instance error : '
                .get_class($entity).
                ' VS '.
                $this->entityClass);
        }
    }

    /**
     * @param DomainEntityInterface $entity
     *
     * @return bool
     *
     * @throws \Exception
     */
    public function exists(DomainEntityInterface $entity): bool
    {
        $this->checkInstance($entity);

        foreach ($this as $cEntity) {
            if ($entity->equals($cEntity)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param DomainEntityInterface $entity
     *
     */
    public function quickAppend($entity): void
    {
        parent::append($entity);
    }


    /**
     * @param DomainEntityInterface $entity
     *
     * @throws \Exception
     */
    public function append($entity): void
    {
        $this->checkInstance($entity);

        if (!$this->exists($entity)) {
            parent::append($entity);
        }
    }

    /**
     * @param DomainEntityInterface $entity
     *
     * @throws \Exception
     */
    public function remove($entity): void
    {
        $this->checkInstance($entity);

        foreach ($this as $index => $cEntity) {
            if ($entity->equals($cEntity)) {
                $this->offsetUnset($index);
            }
        }
    }

    public function isEmpty(): bool
    {
        return $this->count() === 0;
    }
}

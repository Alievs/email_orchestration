<?php

namespace App\Domain\Entity;

use App\Domain\Entity\Entity\DomainEntity;
use App\Domain\Entity\Entity\DomainEntityInterface;
use App\Domain\ValueObject\Sequence\DelayPolicy;

class SequenceStep extends DomainEntity
{
    protected int $orderId;
    protected DelayPolicy $delayPolicy;
    protected ?string $sendingWindow;

    public function __construct(
        ?int $id,
        int $orderId,
        DelayPolicy $delayPolicy,
        ?string $sendingWindow = null,
    ) {
        $this->orderId       = $orderId;
        $this->delayPolicy   = $delayPolicy;
        $this->sendingWindow = $sendingWindow;

        parent::__construct($id);
    }

    public static function create(
        int $orderId,
        DelayPolicy $delayPolicy,
        ?string $sendingWindow = null,
    ): self {
        return new self(null, $orderId, $delayPolicy, $sendingWindow);
    }

    /**
     * Recalculates the delay — Rich: the step automatically knows how to update the policy.
     * You can't simply overwrite the field from the outside.
     */
    public function updateDelayPolicy(DelayPolicy $newPolicy): void
    {
        if ($this->delayPolicy->equals($newPolicy)) {
            return; // idempotent — don't change anything if nothing has changed.
        }

        $this->delayPolicy = $newPolicy;
    }

    public function reorder(int $newOrderId): void
    {
        if ($newOrderId < 1) {
            throw new \InvalidArgumentException(
                "orderId must be >= 1, got {$newOrderId}"
            );
        }

        $this->orderId = $newOrderId;
    }

    public function equals(DomainEntityInterface $other): bool
    {
        if (null === $other->getId()->getValue() || null === $this->getId()->getValue()) {
            return $other->getOrderId() === $this->getOrderId();
        }

        return parent::equals($other);
    }

    public function getOrderId(): int            { return $this->orderId; }
    public function getDelayPolicy(): DelayPolicy { return $this->delayPolicy; }
    public function getSendingWindow(): ?string   { return $this->sendingWindow; }
}

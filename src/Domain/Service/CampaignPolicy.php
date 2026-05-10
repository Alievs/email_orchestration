<?php

namespace App\Domain\Service;

use App\Domain\Entity\Sequence;
use App\Domain\Exception\Sequence\CannotActivateSequenceException;

final class CampaignPolicy
{
    /**
     * Called from Sequence::activate() — the aggregate delegates
     * complex validation to policy, but remains responsible
     * for emitting events and changing status.
     */
    public function assertCanActivate(Sequence $sequence): void
    {
        if (empty($sequence->getSenderEmail())) {
            throw new CannotActivateSequenceException(
                'Cannot activate sequence without sender email'
            );
        }

        if ($sequence->getSequenceEmailCollection()->isEmpty()) {
            throw new CannotActivateSequenceException(
                'Cannot activate sequence with no steps'
            );
        }

        $hasPublished = false;
        foreach ($sequence->getSequenceEmailCollection() as $email) {
            if ($email->getStatus() === 'published') {
                $hasPublished = true;
                break;
            }
        }

        if (!$hasPublished) {
            throw new CannotActivateSequenceException(
                'Cannot activate sequence: at least one email must be published'
            );
        }
    }

    /**
     * Used as a guard in Sequence::appendSequenceEmail().
     * A separate method so that it can be checked without throwing an exception.
     */
    public function canAddStep(Sequence $sequence): bool
    {
        return !$sequence->getStatus()->isTerminal();
    }

    /**
     * The orderId sequence must be without gaps: 1, 2, 3...
     * Checked before positioning.
     */
    public function assertValidOrdering(array $ordering): void
    {
        $ids = array_column($ordering, 'orderId');
        sort($ids);

        foreach ($ids as $i => $id) {
            if ($id !== $i + 1) {
                throw new \DomainException(
                    "Invalid ordering: expected orderId " . ($i + 1) . ", got {$id}"
                );
            }
        }
    }
}

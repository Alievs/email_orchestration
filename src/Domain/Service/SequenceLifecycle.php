<?php

namespace App\Domain\Service;

use App\Domain\Entity\Sequence;

final class SequenceLifecycle
{
    public function __construct(
        private readonly CampaignPolicy $policy,
    ) {}

    public function activate(Sequence $sequence): void
    {
        $sequence->activate($this->policy);
    }

    public function pause(Sequence $sequence, string $reason = 'manual'): void
    {
        $sequence->pause($reason);
    }

    public function archive(Sequence $sequence): void
    {
        $sequence->archive();
    }

    public function canActivate(Sequence $sequence): bool
    {
        try {
            $this->policy->assertCanActivate($sequence);
            return true;
        } catch (\DomainException) {
            return false;
        }
    }
}

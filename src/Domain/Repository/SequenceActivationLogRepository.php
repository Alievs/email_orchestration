<?php

namespace App\Domain\Repository;

interface SequenceActivationLogRepository
{
    /** Returns false if the pair already exists — INSERT IGNORE semantics */
    public function tryRecord(string $eventId, int $contactId): bool;
}

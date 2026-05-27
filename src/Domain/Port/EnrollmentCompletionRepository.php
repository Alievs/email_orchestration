<?php

namespace App\Domain\Port;

interface EnrollmentCompletionRepository
{
    public function markCompleted(int $sequenceId, int $contactId): void;
}

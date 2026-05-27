<?php

namespace App\Domain\Port;

use App\Domain\Entity\Contact;
use App\Domain\Entity\SequenceEmail;

/**
 * Read-only query port for loading entities needed by scheduling handlers.
 * Separated from write repositories — handlers only read here,
 * writes go through DeliveryScheduler.
 *
 * Implementations live in Infrastructure\Query.
 */
interface SchedulingDataQuery
{
    /**
     * Returns the first SequenceEmail (step orderId=1) for a sequence,
     * with its SequenceStep and DelayPolicy fully hydrated.
     * Returns null if sequence has no published emails.
     */
    public function findFirstEmailBySequence(int $sequenceId): ?SequenceEmail;

    /**
     * Returns the SequenceEmail attached to a given step,
     * with SequenceStep and DelayPolicy hydrated.
     * Returns null if step has no email (shouldn't happen in valid data).
     */
    public function findEmailByStep(int $stepId): ?SequenceEmail;

    /**
     * Returns the next published SequenceEmail after $afterOrderId (step.order_id).
     * Used by OutboxWorker after SequenceEmailSent to advance the contact.
     */
    public function findNextEmailInSequence(int $sequenceId, int $afterOrderId): ?SequenceEmail;

    /**
     * Returns the SequenceEmail by its own ID,
     * with SequenceStep and DelayPolicy hydrated.
     * Used by SequenceEmailRescheduledHandler.
     */
    public function findEmailById(int $sequenceEmailId): ?SequenceEmail;

    /**
     * Returns a Contact entity by ID.
     * Needed to pass into DeliveryScheduler::schedule().
     */
    public function findContact(int $contactId): ?Contact;
}

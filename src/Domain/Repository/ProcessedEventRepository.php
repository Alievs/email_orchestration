<?php

namespace App\Domain\Repository;

interface ProcessedEventRepository
{
    /**
     * Returns true if this idempotency key was already processed.
     * Key format: '{event_type}.{providerMessageId}.{callbackType}'
     * e.g. 'step_completed.mg-abc123.open'
     */
    public function exists(string $idempotencyKey): bool;

    /**
     * updated from markDone() to tryMarkDone()
     * Atomically marks key as processed.
     * Returns false if the key was already processed by a concurrent worker.
     * Backed by INSERT IGNORE (MySQL) or SET NX PX (Redis).
     */
    public function tryMarkDone(
        string $idempotencyKey,
        \DateTimeImmutable $occurredAt
    ): bool;
}

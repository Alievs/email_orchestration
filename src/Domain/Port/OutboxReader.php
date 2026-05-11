<?php

namespace App\Domain\Port;

interface OutboxReader
{
    /**
     * No locks—just a list of unpublished record IDs.
     * Called outside a transaction, does not hold locks.
     *
     * @return int[]
     */
    public function fetchPendingIds(int $limit): array;

    /**
     * SELECT FOR UPDATE SKIP LOCKED on one record by ID.
     * Call only within an active transaction.
     * Returns null if the record is already locked by another worker or published.
     */
    public function lockAndFetch(int $id): ?OutboxRecord;

    /**
     * Marks the post as published.
     * Call only after a successful handle() within the same transaction.
     */
    public function markPublished(int $id): void;
}

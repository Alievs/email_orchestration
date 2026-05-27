<?php

namespace App\Domain\Port;

interface TransactionManager
{
    /**
     * Executes the callable in a single DB transaction.
     * If an exception occurs, a rollback occurs; the exception is rethrown.
     */
    public function run(callable $fn): mixed;
}

<?php

namespace App\Infrastructure\Transaction;

use App\Domain\Port\TransactionManager;
use Doctrine\DBAL\Connection;

final class DbalTransactionManager implements TransactionManager
{
    public function __construct(
        private readonly Connection $connection,
    ) {}

    public function run(callable $fn): mixed
    {
        $this->connection->beginTransaction();

        try {
            $result = $fn();
            $this->connection->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->connection->rollBack();
            throw $e;
        }
    }
}

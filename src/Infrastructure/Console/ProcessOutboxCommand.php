<?php

namespace App\Infrastructure\Console;

use App\Application\Worker\OutboxWorker;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

final class ProcessOutboxCommand extends Command
{
    protected static $defaultName = 'app:outbox:process';

    public function __construct(
        private readonly OutboxWorker $worker,
    ) {
        parent::__construct();
    }

    // ProcessOutboxCommand — no transaction, just an entry point
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->worker->run(batchSize: 100);
        return Command::SUCCESS;
    }
}

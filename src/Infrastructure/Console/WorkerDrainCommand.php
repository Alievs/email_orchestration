<?php

namespace App\Infrastructure\Console;

use App\Infrastructure\Rollout\InFlightTracker;
use Redis;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Gracefully drains in-flight messages before a flag toggle.
 *
 * Usage:
 *   php bin/console sequence:worker:drain \
 *     --flag=sequence.new_lifecycle \
 *     --timeout=120
 *
 * Steps:
 *   1. Set drain_lock — new messages skip handler, go to waiting queue
 *   2. Poll in_flight counter until it reaches 0
 *   3. Report safe to toggle
 *
 * On timeout: exits with FAILURE — do not toggle the flag.
 * The operator must investigate why messages are stuck.
 */
#[AsCommand(
    name:        'sequence:worker:drain',
    description: 'Wait for in-flight messages to finish before toggling a feature flag',
)]
final class WorkerDrainCommand extends Command
{
    public function __construct(
        private readonly InFlightTracker $tracker,
        private readonly Redis          $redis,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                name:        'flag',
                shortcut:    'f',
                mode:        InputOption::VALUE_REQUIRED,
                description: 'Feature flag to drain before toggling',
            )
            ->addOption(
                name:        'timeout',
                shortcut:    't',
                mode:        InputOption::VALUE_OPTIONAL,
                description: 'Maximum seconds to wait for drain',
                default:     120,
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $flag    = $input->getOption('flag');
        $timeout = (int) $input->getOption('timeout');

        if (empty($flag)) {
            $output->writeln('<error>--flag is required</error>');
            return Command::FAILURE;
        }

        $output->writeln("<info>Draining flag: {$flag}</info>");

        // Step 1: set drain lock with generous TTL
        $lockKey = "drain_lock:{$flag}";
        $this->redis->set($lockKey, 1, ['EX' => $timeout + 60]);
        $output->writeln('<comment>Drain lock set. No new messages will start.</comment>');

        // Step 2: poll until drained or timeout
        $deadline = time() + $timeout;

        while (time() < $deadline) {
            $inFlight = $this->tracker->getCount($flag);

            if ($inFlight === 0) {
                $output->writeln('<info>Drained successfully. In-flight: 0</info>');
                $this->redis->del($lockKey);

                // Step 3: report safe
                $output->writeln(
                    "<info>Safe to toggle flag: {$flag}</info>"
                );
                return Command::SUCCESS;
            }

            $output->writeln(
                "<comment>In-flight: {$inFlight} — waiting 2s...</comment>"
            );
            sleep(2);
        }

        // Timeout reached
        $remaining = $this->tracker->getCount($flag);
        $output->writeln(
            "<error>Timeout after {$timeout}s. "
            . "Still in-flight: {$remaining}. Do NOT toggle flag.</error>"
        );

        // Release drain lock so workers can continue
        $this->redis->del($lockKey);

        return Command::FAILURE;
    }
}

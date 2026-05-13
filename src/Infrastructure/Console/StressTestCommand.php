<?php

namespace App\Infrastructure\Console;

use App\Infrastructure\Message\InMemory\InMemoryDeadLetterPublisher;
use App\Infrastructure\Provider\StressTest\StressTestPrimaryEmailProvider;
use App\Infrastructure\Provider\StressTest\StressTestProviderConfig;
use App\Infrastructure\Provider\StressTest\StressTestSecondaryEmailProvider;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Messenger\MessageBusInterface;

final class StressTestCommand extends Command
{
    protected static $defaultName = 'app:stress:run';

    public function __construct(
        private readonly StressTestPrimaryEmailProvider   $primary,
        private readonly StressTestSecondaryEmailProvider $secondary,
        private readonly InMemoryDeadLetterPublisher      $dlq,
        private readonly MessageBusInterface              $bus,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('profile', InputArgument::OPTIONAL, 'happyPath|lightChaos|heavyChaos|throttleStorm|terminalHeavy', 'lightChaos');
        $this->addOption('contacts', null, InputOption::VALUE_REQUIRED, 'Number of contacts', 100);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $profile = $input->getArgument('profile');
        $config  = match ($profile) {
            'happyPath'     => StressTestProviderConfig::happyPath(),
            'heavyChaos'    => StressTestProviderConfig::heavyChaos(),
            'throttleStorm' => StressTestProviderConfig::throttleStorm(),
            'terminalHeavy' => StressTestProviderConfig::terminalHeavy(),
            default         => StressTestProviderConfig::lightChaos(),
        };
        // dispatch ScheduleDeliveryMessage x N, collect stats
        // ...
        return Command::SUCCESS;
    }
}

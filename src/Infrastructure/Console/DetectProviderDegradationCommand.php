<?php

namespace App\Infrastructure\Console;

use App\Infrastructure\Telemetry\ProviderDegradationDetector;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:provider:detect-degradation')]
final class DetectProviderDegradationCommand extends Command
{
    // The list of providers is taken from the config file and is not hardcoded.
    // Can be passed as an argument to pet-project.
    public function __construct(
        private readonly ProviderDegradationDetector $detector,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument(
            'providers',
            InputArgument::IS_ARRAY | InputArgument::OPTIONAL,
            'Provider names to check',
            ['primary', 'secondary'],
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $providers = $input->getArgument('providers');

        foreach ($providers as $provider) {
            $report = $this->detector->detect($provider);

            if ($report->isDegraded) {
                $output->writeln(sprintf(
                    '<error>[DEGRADED] %s — signals: %s</error>',
                    $provider,
                    implode(', ', $report->signalNames()),
                ));
            } else {
                $output->writeln(sprintf('<info>[OK] %s</info>', $provider));
            }
        }

        return Command::SUCCESS;
    }
}

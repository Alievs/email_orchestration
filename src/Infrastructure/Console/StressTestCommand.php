<?php

namespace App\Infrastructure\Console;

use App\Domain\Enum\ErrorClass;
use App\Domain\Exception\Sequence\HardBounceException;
use App\Domain\Exception\Sequence\InvalidEmailAddressException;
use App\Domain\Port\SendEmailRequest;
use App\Infrastructure\Exception\Provider\ProviderRateLimitException;
use App\Infrastructure\Exception\Provider\ProviderTimeoutException;
use App\Infrastructure\Exception\Provider\ProviderUnavailableException;
use App\Infrastructure\Logging\CorrelationContext;
use App\Infrastructure\Message\InMemory\InMemoryDeadLetterPublisher;
use App\Infrastructure\Message\ScheduleDeliveryMessage;
use App\Infrastructure\Provider\StressTest\StressTestPrimaryEmailProvider;
use App\Infrastructure\Provider\StressTest\StressTestProviderConfig;
use App\Infrastructure\Provider\StressTest\StressTestSecondaryEmailProvider;
use App\Infrastructure\Telemetry\SequenceMetricsCollector;
use Redis;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
#[AsCommand(
    name:        'app:stress:run',
)]
final class StressTestCommand extends Command
{
    public function __construct(
        private readonly MessageBusInterface              $bus,
        private readonly SequenceMetricsCollector         $metrics,
        private readonly Redis                            $redis,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('profile', InputArgument::OPTIONAL, 'happyPath|lightChaos|heavyChaos|throttleStorm|terminalHeavy', 'lightChaos');
        $this->addOption('contacts', null, InputOption::VALUE_REQUIRED, 'Number of contacts', 100);
        $this->addOption('dispatch', null, InputOption::VALUE_NONE, 'Dispatch to RabbitMQ instead of calling providers directly');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $profile  = $input->getArgument('profile');
        $contacts = (int) $input->getOption('contacts');
        $dispatch = (bool) $input->getOption('dispatch');

        $config = match ($profile) {
            'happyPath'     => StressTestProviderConfig::happyPath(),
            'heavyChaos'    => StressTestProviderConfig::heavyChaos(),
            'throttleStorm' => StressTestProviderConfig::throttleStorm(),
            'terminalHeavy' => StressTestProviderConfig::terminalHeavy(),
            default         => StressTestProviderConfig::lightChaos(),
        };
        $config->latencyMinMs = 0;
        $config->latencyMaxMs = 0;

        $this->redis->set('stress_test_profile', $profile);

        $output->writeln(sprintf(
            "Running <info>%s</info> with <info>%d</info> contacts [mode: <comment>%s</comment>]...",
            $profile,
            $contacts,
            $dispatch ? 'dispatch → RabbitMQ' : 'direct → provider',
        ));

        if ($dispatch) {
            return $this->runDispatchMode($output, $contacts);
        }

        return $this->runDirectMode(
            $output,
            $contacts,
            new StressTestPrimaryEmailProvider($config),
            new StressTestSecondaryEmailProvider(),
        );
    }
    private function runDispatchMode(
        OutputInterface $output,
        int             $contacts,
    ): int {
        $dispatched = 0;
        $failed     = 0;
        // Накапливаем дельты по каждому вызову — найдём где именно растёт
        $deltaMsg      = 0;  // new ScheduleDeliveryMessage()
        $deltaBus      = 0;  // bus->dispatch()

        // Initialize once for the entire run—otherwise, CorrelationDispatchMiddleware
        // will throw and catch a LogicException on each of the 100k iterations
        CorrelationContext::initialize();

        for ($i = 1; $i <= $contacts; $i++) {
            try {
                $m0  = memory_get_usage(false);
                $msg = new ScheduleDeliveryMessage(sequenceEmailId: $i, contactId: $i);

                $m1  = memory_get_usage(false);
                $this->bus->dispatch($msg);
                unset($msg);

                $m2  = memory_get_usage(false);

                $deltaMsg += $m1 - $m0;
                $deltaBus += $m2 - $m1;

                $dispatched++;
            } catch (\Throwable $e) {
                $output->writeln("<error>Dispatch failed: {$e->getMessage()}</error>");
                $failed++;
            }

            if ($i % 1000 === 0) {
                $output->writeln(sprintf(
                    '  dispatched: <info>%d</info>/%d  actual: <comment>%.1f MB</comment>  '
                    . '| msg: <comment>%+.0f b</comment>  bus: <comment>%+.0f b</comment>',
                    $i,
                    $contacts,
                    memory_get_usage(false) / 1024 / 1024,
                    $deltaMsg / $i,   // среднее байт на итерацию от new ScheduleDeliveryMessage
                    $deltaBus / $i,   // среднее байт на итерацию от bus->dispatch()
                ));
            }
        }

        $output->writeln(sprintf(
            "Done. dispatched=<info>%d</info> failed=<comment>%d</comment>",
            $dispatched,
            $failed,
        ));
        $output->writeln(
            "Now run consumers: <comment>php bin/console messenger:consume async --limit={$contacts}</comment>"
        );

        return Command::SUCCESS;
    }

    private function runDirectMode(
        OutputInterface $output,
        int $contacts,
        StressTestPrimaryEmailProvider $primary,
        StressTestSecondaryEmailProvider $secondary,
    ): int {
        $dlq = new InMemoryDeadLetterPublisher();

        $primary->resetStats();
        $secondary->resetStats();

        for ($i = 1; $i <= $contacts; $i++) {
            $request = new SendEmailRequest(
                contactId:       $i,
                sequenceEmailId: $i,
                toEmail:         "contact{$i}@example.com",
                subject:         'test',
                content:         'test2',
                senderEmail:     'test@gmail.com',
            );

            $start = microtime(true);

            try {
                $primary->send($request);
                $duration = microtime(true) - $start;

                $this->metrics->recordDelivery('primary', 'sent', $duration);

                // Simulating ESP webhook callbacks
                if (random_int(1, 100) <= 60) { $this->metrics->recordCallback('primary', 'open'); }
                if (random_int(1, 100) <= 10) { $this->metrics->recordCallback('primary', 'click'); }
                if (random_int(1, 100) <= 5)  { $this->metrics->recordCallback('primary', 'bounce_soft'); }
                if (random_int(1, 100) <= 2)  { $this->metrics->recordCallback('primary', 'open', duplicate: true); }

            } catch (HardBounceException | InvalidEmailAddressException $e) {
                $this->metrics->recordDelivery('primary', 'failed', microtime(true) - $start);
                $this->metrics->recordDeadLetter('primary', ErrorClass::TERMINAL);
                $dlq->publish(new Envelope($request), $e);  // ← $dlq локальный

            } catch (ProviderRateLimitException $e) {
                $this->metrics->recordRetry('primary', ErrorClass::THROTTLE);
                $this->metrics->recordDelivery('primary', 'failed', microtime(true) - $start);

            } catch (ProviderTimeoutException $e) {
                $this->metrics->recordRetry('primary', ErrorClass::TIMEOUT);
                $this->metrics->recordDelivery('primary', 'failed', microtime(true) - $start);

                try {
                    $secondary->send($request);
                    $this->metrics->recordDelivery('secondary', 'sent', microtime(true) - $start);
                } catch (\Throwable $se) {
                    $this->metrics->recordDeadLetter('secondary', ErrorClass::TIMEOUT);
                    $dlq->publish(new Envelope($request), $e, $se);  // ← $dlq локальный
                }

            } catch (ProviderUnavailableException $e) {
                $this->metrics->recordRetry('primary', ErrorClass::SERVER_ERROR);
                $this->metrics->recordDelivery('primary', 'failed', microtime(true) - $start);
            }

            $this->metrics->recordQueueLag('sequence', 0.0);
        }

        $stats = $primary->getStats();
        $output->writeln(sprintf(
            "Done. total=%d sent=%d failed=%d dead_letters=%d",
            $stats['total'],
            $stats['success'],
            $stats['total'] - $stats['success'],
            $dlq->count(),
        ));

        return Command::SUCCESS;
    }
}

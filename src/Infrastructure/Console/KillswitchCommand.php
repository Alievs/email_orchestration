<?php

namespace App\Infrastructure\Console;

use App\Infrastructure\Rollout\FeatureFlags;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Emergency rollback — disables one or all feature flags instantly.
 *
 * Usage:
 *   php bin/console sequence:killswitch --scope=all
 *   php bin/console sequence:killswitch --scope=retry
 *   php bin/console sequence:killswitch --scope=lifecycle
 *   php bin/console sequence:killswitch --scope=logging
 *
 * Reaction time: < 30 seconds.
 * Workers check flags on every message — no restart needed.
 *
 * Every activation is written to the audit log with operator
 * identity, hostname, timestamp and scope.
 */
#[AsCommand(
    name:        'sequence:killswitch',
    description: 'Emergency rollback — disable feature flags by scope',
)]
final class KillswitchCommand extends Command
{
    /**
     * Scopes map to flag groups.
     * 'all' disables everything — full rollback to legacy.
     * Partial scopes allow surgical rollback of one subsystem.
     */
    private const SCOPES = [
        'all' => [
            FeatureFlags::NEW_LIFECYCLE,
            FeatureFlags::NEW_RETRY_POLICY,
            FeatureFlags::NEW_FALLBACK_CHAIN,
            FeatureFlags::NEW_TELEMETRY,
            FeatureFlags::CORRELATION_LOGGING,
            FeatureFlags::SECONDARY_PROVIDER,
        ],
        'lifecycle' => [
            FeatureFlags::NEW_LIFECYCLE,
        ],
        'retry' => [
            FeatureFlags::NEW_RETRY_POLICY,
            FeatureFlags::NEW_FALLBACK_CHAIN,
        ],
        'logging' => [
            FeatureFlags::CORRELATION_LOGGING,
            FeatureFlags::NEW_TELEMETRY,
        ],
        'provider' => [
            FeatureFlags::SECONDARY_PROVIDER,
        ],
    ];

    public function __construct(
        private readonly FeatureFlags    $featureFlags,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            name:        'scope',
            shortcut:    's',
            mode:        InputOption::VALUE_OPTIONAL,
            description: 'Scope to disable: all|lifecycle|retry|logging|provider',
            default:     'all',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $scope = $input->getOption('scope');

        if (!array_key_exists($scope, self::SCOPES)) {
            $output->writeln(
                '<error>Unknown scope: ' . $scope . '. '
                . 'Valid: ' . implode(', ', array_keys(self::SCOPES)) . '</error>'
            );
            return Command::FAILURE;
        }

        $flags = self::SCOPES[$scope];

        $output->writeln(
            "<error>⚡ KILLSWITCH ACTIVATED — scope: {$scope}</error>"
        );

        foreach ($flags as $flag) {
            $this->featureFlags->disable($flag);
            $output->writeln("  <comment>disabled:</comment> {$flag}");
        }

        /**
         * Audit log — who ran this, when, from where.
         * Searchable in Kibana: event:"rollout.killswitch_activated"
         */
        $this->logger->warning('rollout.killswitch_activated', [
            'scope'    => $scope,
            'flags'    => $flags,
            'operator' => get_current_user(),
            'hostname' => gethostname(),
        ]);

        $output->writeln(
            '<info>Done. Workers will use legacy path on next message.</info>'
        );
        $output->writeln(
            '<info>Reaction time: < 30 seconds. No worker restart needed.</info>'
        );

        return Command::SUCCESS;
    }
}

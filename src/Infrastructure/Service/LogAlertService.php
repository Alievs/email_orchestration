<?php

namespace App\Infrastructure\Service;

use Psr\Log\LoggerInterface;

/**
 * Default implementation — logs to a dedicated alert channel.
 * Replace body of warning()/critical() with your actual
 * PagerDuty/Slack/OpsGenie SDK calls.
 * Interface stays the same — swap implementation in services.yaml.
 */
final class LogAlertService implements AlertService
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {}

    public function warning(string $event, array $context = []): void
    {
        $this->logger->warning($event, array_merge($context, [
            'alert_severity' => 'warning',
        ]));
    }

    public function critical(string $event, array $context = []): void
    {
        $this->logger->critical($event, array_merge($context, [
            'alert_severity' => 'critical',
        ]));
    }
}

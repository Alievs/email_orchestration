<?php

namespace App\Infrastructure\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Monolog processor — automatically enriches every log record
 * with the current correlation context.
 *
 * Registered globally in monolog.yaml:
 *   monolog:
 *     processors:
 *       - App\Infrastructure\Logging\CorrelationProcessor
 *
 * This means ALL channels (app, console, worker) get correlation
 * fields without any manual passing.
 */
final class CorrelationProcessor implements ProcessorInterface
{
    public function __invoke(LogRecord $record): LogRecord
    {
        $context = CorrelationContext::toArray();

        if (empty($context)) {
            return $record;
        }

        return $record->with(
            extra: array_merge($record->extra, $context)
        );
    }
}

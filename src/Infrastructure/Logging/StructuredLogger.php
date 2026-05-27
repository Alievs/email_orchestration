<?php

namespace App\Infrastructure\Logging;

use Psr\Log\LoggerInterface;

/**
 * Wrapper over PSR LoggerInterface.
 * Automatically enriches every record with:
 *   - correlation context (via CorrelationContext::toArray())
 *   - app name and environment
 *
 * Injected via services.yaml as the implementation of LoggerInterface:
 *   Psr\Log\LoggerInterface: '@App\Infrastructure\Logging\StructuredLogger'
 *
 */
final class StructuredLogger implements LoggerInterface
{
    public function __construct(
        private readonly LoggerInterface $inner,
        private readonly string          $appName = 'sequence-worker',
        private readonly string          $env     = 'prod',
    ) {}

    public function emergency(string|\Stringable $message, array $context = []): void
    {
        $this->inner->emergency($message, $this->enrich($context));
    }

    public function alert(string|\Stringable $message, array $context = []): void
    {
        $this->inner->alert($message, $this->enrich($context));
    }

    public function critical(string|\Stringable $message, array $context = []): void
    {
        $this->inner->critical($message, $this->enrich($context));
    }

    public function error(string|\Stringable $message, array $context = []): void
    {
        $this->inner->error($message, $this->enrich($context));
    }

    public function warning(string|\Stringable $message, array $context = []): void
    {
        $this->inner->warning($message, $this->enrich($context));
    }

    public function notice(string|\Stringable $message, array $context = []): void
    {
        $this->inner->notice($message, $this->enrich($context));
    }

    public function info(string|\Stringable $message, array $context = []): void
    {
        $this->inner->info($message, $this->enrich($context));
    }

    public function debug(string|\Stringable $message, array $context = []): void
    {
        $this->inner->debug($message, $this->enrich($context));
    }

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $this->inner->log($level, $message, $this->enrich($context));
    }

    /**
     * Convenience method for logging exceptions with full context.
     * Extracts class, message, code and trace automatically.
     */
    public function exception(
        string $event,
        \Throwable $e,
        array $extra = []
    ): void {
        $this->inner->error($event, $this->enrich(array_merge($extra, [
            'exception.class'   => $e::class,
            'exception.message' => $e->getMessage(),
            'exception.code'    => $e->getCode(),
            'exception.trace'   => $e->getTraceAsString(),
        ])));
    }

    private function enrich(array $context): array
    {
        return array_merge(
            CorrelationContext::toArray(),
            [
                'app' => $this->appName,
                'env' => $this->env,
            ],
            $context
        );
    }
}

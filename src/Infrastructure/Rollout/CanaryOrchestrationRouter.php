<?php

namespace App\Infrastructure\Rollout;

use App\Infrastructure\Message\SendSequenceEmailMessage;
use App\Infrastructure\Telemetry\SequenceMetricsCollector;
use Psr\Log\LoggerInterface;

/**
 * Single point of divergence between new and legacy orchestration.
 *
 * No other class in the system knows about the rollout —
 * they receive either new or legacy handler transparently.
 *
 * Safety net: if new path throws, automatically falls back
 * to legacy and logs the incident. This means a bug in new
 * orchestration degrades gracefully instead of dropping emails.
 *
 * Safety net is disabled once flag reaches 100% and
 * legacy handler is scheduled for removal.
 */
final class CanaryOrchestrationRouter
{
    public function __construct(
        private readonly FeatureFlags                $flags,
        private readonly NewOrchestrationHandler     $newHandler,
        private readonly LegacyOrchestrationHandler  $legacyHandler,
        private readonly ShadowModeRunner            $shadow,
        private readonly InFlightTracker             $tracker,
        private readonly SequenceMetricsCollector    $metrics,
        private readonly LoggerInterface             $logger,
    ) {}

    public function route(SendSequenceEmailMessage $message): void
    {
        $flag      = FeatureFlags::NEW_LIFECYCLE;
        $useNew    = $this->flags->isEnabled($flag, $message->groupId);
        $useShadow = $this->flags->isEnabled(FeatureFlags::SHADOW_MODE, $message->groupId);

        $this->tracker->increment($flag);
        $start = hrtime(true);

        try {
            if ($useShadow) {
                // Phase 0: legacy is going into prod, new — being observed
                $this->shadow->run(
                    $message,
                    fn() => $this->legacyHandler->handle($message),
                    fn() => $this->newHandler->handle($message),
                );
                $duration = (hrtime(true) - $start) / 1e9;
                $this->metrics->recordOrchestrationPath('shadow', 'success', $duration);
                return;
            }
            $path = $useNew ? 'new' : 'legacy';

            $this->logger->info('orchestration.routing', [
                'path'     => $path,
                'group_id' => $message->groupId,
            ]);

            $useNew
                ? $this->newHandler->handle($message)
                : $this->legacyHandler->handle($message);

            $duration = (hrtime(true) - $start) / 1e9;
            $this->metrics->recordOrchestrationPath($path, 'success', $duration);
        } catch (\Throwable $e) {
            $duration = (hrtime(true) - $start) / 1e9;
            $this->metrics->recordOrchestrationPath($useNew ? 'new' : 'legacy', 'error', $duration);

            /**
             * New path failed — fall back to legacy as safety net.
             * Only active while flag < 100%.
             * Once legacy is removed this catch block goes with it.
             */
            if ($useNew) {
                $this->logger->warning('orchestration.new_path_failed_fallback_to_legacy', [
                    'group_id'          => $message->groupId,
                    'exception.class'   => $e::class,
                    'exception.message' => $e->getMessage(),
                ]);

                $this->legacyHandler->handle($message);
                // ← legacy-fallback metric
                $this->metrics->recordOrchestrationPath('legacy', 'success',
                    (hrtime(true) - $start) / 1e9
                );
                return;
            }

            throw $e;
        } finally {
            $this->tracker->decrement($flag);   // ← always, even with exception
        }
    }
}

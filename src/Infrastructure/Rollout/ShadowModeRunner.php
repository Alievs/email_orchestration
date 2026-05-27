<?php

namespace App\Infrastructure\Rollout;

use App\Infrastructure\Message\SendSequenceEmailMessage;
use App\Infrastructure\Telemetry\SequenceMetricsCollector;
use Psr\Log\LoggerInterface;

/**
 * Shadow mode: runs new (candidate) handler alongside legacy
 * without affecting production outcome.
 *
 * Legacy result always goes to production.
 * Candidate result is compared and divergences are logged/metered.
 *
 * Used in Phase 0 of rollout plan — before any real traffic
 * is switched to the new path. Zero risk: candidate errors
 * are swallowed, legacy errors propagate normally.
 *
 * Divergence metric: sequence_shadow_divergence_total
 * Match metric:      sequence_shadow_match_total
 *
 * When divergence_total == 0 over 48h → safe to start canary (Phase 1).
 */
final class ShadowModeRunner
{
    public function __construct(
        private readonly SequenceMetricsCollector $metrics,
        private readonly LoggerInterface          $logger,
    ) {}

    public function run(
        SendSequenceEmailMessage $message,
        callable $legacy,
        callable $candidate,
    ): void {
        // ── Legacy — goes to production ───────────────────────────
        $legacyResult = null;
        $legacyError  = null;

        try {
            $legacyResult = ($legacy)($message);
        } catch (\Throwable $e) {
            $legacyError = $e;
        }

        // ── Candidate — observed only, never affects production ───
        try {
            $candidateResult = ($candidate)($message);
            $this->compare($legacyResult, $candidateResult, $message);

        } catch (\Throwable $e) {
            /**
             * Candidate error is swallowed — it must never affect
             * the production outcome. Log it so we can fix the new
             * code before switching real traffic.
             */
            $this->logger->warning('shadow.candidate_error', [
                'sequence_id'       => $message->sequenceId,
                'group_id'          => $message->groupId,
                'exception.class'   => $e::class,
                'exception.message' => $e->getMessage(),
            ]);

            $this->metrics->recordShadowDivergence($message->sequenceId);
        }

        // ── Re-throw legacy error if it failed ────────────────────
        if ($legacyError !== null) {
            throw $legacyError;
        }
    }

    private function compare(
        mixed $legacy,
        mixed $candidate,
        SendSequenceEmailMessage $message,
    ): void {
        if ($legacy !== $candidate) {
            $this->logger->warning('shadow.result_divergence', [
                'sequence_id' => $message->sequenceId,
                'group_id'    => $message->groupId,
                'legacy'      => $this->serialize($legacy),
                'candidate'   => $this->serialize($candidate),
            ]);

            $this->metrics->recordShadowDivergence($message->sequenceId);
            return;
        }

        $this->metrics->recordShadowMatch($message->sequenceId);
    }

    private function serialize(mixed $value): mixed
    {
        if (is_object($value)) {
            return $value::class;
        }

        return $value;
    }
}

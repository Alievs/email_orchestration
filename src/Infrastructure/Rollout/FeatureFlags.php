<?php

namespace App\Infrastructure\Rollout;

use Psr\Log\LoggerInterface;

final class FeatureFlags
{
    /**
     * One constant per independently deployable feature.
     * Granularity is intentional — rolling back retry logic
     * must never affect lifecycle or logging.
     */
    public const SHADOW_MODE         = 'sequence.shadow_mode';
    public const NEW_LIFECYCLE       = 'sequence.new_lifecycle';
    public const NEW_RETRY_POLICY    = 'sequence.new_retry_policy';
    public const NEW_FALLBACK_CHAIN  = 'sequence.new_fallback_chain';
    public const NEW_TELEMETRY       = 'sequence.new_telemetry';
    public const CORRELATION_LOGGING = 'sequence.correlation_logging';
    public const SECONDARY_PROVIDER  = 'sequence.secondary_provider';

    public function __construct(
        private readonly \Redis          $redis,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Three-tier resolution, checked in priority order:
     *
     * 1. Group override — explicit on/off for a specific groupId.
     *    Used for internal/canary groups during early rollout.
     *
     * 2. Percentage rollout — deterministic by groupId % 100.
     *    groupId 0–9  → in 10% rollout
     *    groupId 0–24 → in 25% rollout
     *    Same groupId always gets the same answer — no flapping.
     *
     * 3. Global flag — simple on/off for everyone.
     *
     * Redis unavailable → return false (legacy path).
     * Never throw — a logging/flag system must not break delivery.
     */
    public function isEnabled(string $flag, ?int $groupId = null): bool
    {
        try {
            // 1. Group override
            if ($groupId !== null) {
                $groupKey = "feature_flag:{$flag}:group:{$groupId}";
                $val      = $this->redis->get($groupKey);

                if ($val !== false) {
                    return (bool) $val;
                }
            }

            // 2. Percentage rollout
            $pct = (int) ($this->redis->get("feature_flag:{$flag}:pct") ?: 0);

            if ($pct > 0 && $groupId !== null) {
                return ($groupId % 100) < $pct;
            }

            // 3. Global on/off
            return (bool) $this->redis->get("feature_flag:{$flag}");

        } catch (\Throwable) {
            $this->logger->warning('feature_flags.redis_unavailable', [
                'flag' => $flag,
            ]);

            // Safe default: always legacy path
            return false;
        }
    }

    // ── Write methods (used by CLI commands) ───────────────────────

    public function enable(string $flag): void
    {
        $this->redis->set("feature_flag:{$flag}", 1);
    }

    public function disable(string $flag): void
    {
        $this->redis->set("feature_flag:{$flag}", 0);
    }

    /**
     * Percentage rollout: 0 disables, 100 enables for everyone.
     * php bin/console feature:set sequence.new_lifecycle --pct=10
     */
    public function setPercent(string $flag, int $pct): void
    {
        if ($pct < 0 || $pct > 100) {
            throw new \InvalidArgumentException(
                "Percentage must be 0–100, got {$pct}"
            );
        }

        $this->redis->set("feature_flag:{$flag}:pct", $pct);
    }

    /**
     * Explicit override for a single group.
     * php bin/console feature:set sequence.new_lifecycle --group=42 --enable
     */
    public function setGroup(string $flag, int $groupId, bool $enabled): void
    {
        $this->redis->set(
            "feature_flag:{$flag}:group:{$groupId}",
            (int) $enabled
        );
    }

    public function getPercent(string $flag): int
    {
        return (int) ($this->redis->get("feature_flag:{$flag}:pct") ?: 0);
    }

    public function isGloballyEnabled(string $flag): bool
    {
        return (bool) $this->redis->get("feature_flag:{$flag}");
    }
}

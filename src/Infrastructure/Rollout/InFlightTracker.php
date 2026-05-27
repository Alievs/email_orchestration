<?php

namespace App\Infrastructure\Rollout;

/**
 * Tracks how many messages are currently being processed
 * for a given feature flag.
 *
 * Used by WorkerDrainCommand to wait until all in-flight
 * messages finish before toggling a flag — prevents a message
 * from starting on the old path and finishing on the new one.
 *
 * increment() → called when handler starts
 * decrement() → called when handler finishes (success or failure)
 *
 * Lua script in decrement() prevents the counter from going
 * below zero — guards against race conditions during worker startup
 * where decrement could arrive before increment.
 */
final class InFlightTracker
{
    public function __construct(
        private readonly \Redis $redis,
    ) {}

    public function increment(string $flag): void
    {
        $this->redis->incr($this->key($flag));
    }

    public function decrement(string $flag): void
    {
        /**
         * Lua script: atomic check-and-decrement.
         * Only decrements if current value > 0.
         * Prevents negative counts from startup race conditions.
         */
        $this->redis->eval(
            <<<LUA
            local v = redis.call('get', KEYS[1])
            if v and tonumber(v) > 0 then
                return redis.call('decr', KEYS[1])
            end
            return 0
            LUA,
            [$this->key($flag)],
            1
        );
    }

    public function getCount(string $flag): int
    {
        return (int) ($this->redis->get($this->key($flag)) ?: 0);
    }

    public function reset(string $flag): void
    {
        $this->redis->del($this->key($flag));
    }

    private function key(string $flag): string
    {
        return "in_flight:{$flag}";
    }
}

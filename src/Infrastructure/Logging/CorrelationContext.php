<?php

namespace App\Infrastructure\Logging;

use Ramsey\Uuid\Uuid;

/**
 * Static correlation context — accessible anywhere in the process
 * without dependency injection.
 *
 * Lifecycle:
 *   HTTP request  → CorrelationMiddleware calls initialize()
 *   Worker message → WorkerLifecycleSubscriber calls reset()
 *                    then CorrelationDispatchMiddleware restores from stamp
 *   Webhook       → WebhookController calls initialize()
 *
 * reset() MUST be called at the start of each worker cycle —
 * not at the end — to prevent context leaking into the next message
 * if the handler throws.
 */
final class CorrelationContext
{
    private static ?string $correlationId = null;
    private static ?string $causationId   = null;
    private static ?string $sequenceId    = null;
    private static ?string $contactId     = null;
    private static ?string $provider      = null;
    private static ?string $workerName    = null;

    public static function initialize(
        ?string $correlationId = null,
        ?string $causationId   = null,
    ): void {
        self::$correlationId = $correlationId ?? Uuid::uuid4()->toString();
        self::$causationId   = $causationId;
    }

    /**
     * Enriches context with domain-specific fields.
     * Only known fields are accepted — unknown keys are silently ignored.
     */
    public static function enrich(array $extra): void
    {
        $allowed = [
            'sequenceId', 'contactId', 'provider', 'workerName',
        ];

        foreach ($allowed as $field) {
            if (array_key_exists($field, $extra)) {
                self::$$field = $extra[$field] !== null
                    ? (string) $extra[$field]
                    : null;
            }
        }
    }

    /**
     * Returns all non-null context fields as a flat array.
     * Used by CorrelationProcessor and StructuredLogger
     * to enrich every log record automatically.
     */
    public static function toArray(): array
    {
        return array_filter([
            'correlation_id' => self::$correlationId,
            'causation_id'   => self::$causationId,
            'sequence_id'    => self::$sequenceId,
            'contact_id'     => self::$contactId,
            'provider'       => self::$provider,
            'worker'         => self::$workerName,
        ], fn($v) => $v !== null);
    }

    public static function getCorrelationId(): string
    {
        return self::$correlationId
            ?? throw new \LogicException(
                'CorrelationContext not initialized. '
                . 'Call initialize() before accessing correlationId.'
            );
    }

    /**
     * Called at the START of each worker message processing cycle.
     * Clears all fields so previous message context does not leak.
     */
    public static function reset(): void
    {
        self::$correlationId = null;
        self::$causationId   = null;
        self::$sequenceId    = null;
        self::$contactId     = null;
        self::$provider      = null;
        self::$workerName    = null;
    }
}

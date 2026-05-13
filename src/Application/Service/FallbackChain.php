<?php

namespace App\Application\Service;

use App\Domain\Enum\ErrorClass;
use App\Domain\Exception\Sequence\ContactGloballyUnsubscribedException;
use App\Domain\Exception\Sequence\HardBounceException;
use App\Infrastructure\Message\Dlq\DeadLetterPublisher;
use App\Infrastructure\Message\Contract\HasContactId;
use App\Infrastructure\Message\Stamp\SendEmailRequestStamp;
use App\Infrastructure\Provider\SecondaryEmailProvider;
use App\Infrastructure\Repository\ContactRepository;
use App\Infrastructure\Service\AlertService;
use App\Infrastructure\Telemetry\SequenceMetricsCollector;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Envelope;

final class FallbackChain
{
    public function __construct(
        private readonly SecondaryEmailProvider $secondary,
        private readonly ContactRepository      $contacts,
        private readonly DeadLetterPublisher    $deadLetter,
        private readonly AlertService           $alerts,
        private readonly SequenceMetricsCollector $metrics,
        private readonly LoggerInterface        $logger,
    ) {}

    /**
     * Entry point called from RetryMiddleware after retry budget is exhausted.
     *
     * IMPORTANT: this method must never throw.
     * RetryMiddleware always throws UnrecoverableMessageHandlingException after
     * this call — if FallbackChain itself throws, that exception is swallowed and
     * Messenger may redeliver the message instead of parking it.
     * Every branch wraps its side effects in try/catch and logs on failure.
     */
    public function handle(
        ErrorClass $class,
        Envelope $envelope,
        \Throwable $e
    ): void {
        match ($class) {
            /**
             * TIMEOUT exhausted all attempts.
             * Try secondary provider exactly once as last resort.
             * If that also fails → dead-letter with both errors.
             */
            ErrorClass::TIMEOUT
            => $this->trySecondaryProvider($envelope, $e),

            /**
             * SERVER_ERROR: infrastructure problem, not our bug.
             * Dead-letter for manual inspection + critical alert
             * so on-call engineer is notified immediately.
             */
            ErrorClass::SERVER_ERROR
            => $this->handleServerError($envelope, $e),

            /**
             * BAD_DATA: message is malformed and will never succeed.
             * Dead-letter for inspection but no alert —
             * this is a data quality issue, not an outage.
             */
            ErrorClass::BAD_DATA
            => $this->handleBadData($envelope, $e),

            /**
             * TERMINAL: contact permanently unreachable.
             * Update contact record. No dead-letter — an unsubscribed or
             * bounced contact is an expected outcome, not an error.
             */
            ErrorClass::TERMINAL
            => $this->handleTerminal($envelope, $e),

            /**
             * THROTTLE exhausted 8 attempts — very rare.
             * Provider is severely rate-limiting us.
             * Dead-letter so the message is not lost.
             */
            ErrorClass::THROTTLE
            => $this->handleThrottleExhausted($envelope, $e),
        };
    }

    // ── Handlers ──────────────────────────────────────────────────────────────

    private function trySecondaryProvider(
        Envelope $envelope,
        \Throwable $original
    ): void {
        $stamp = $envelope->last(SendEmailRequestStamp::class);

        if ($stamp === null) {
            $this->logger->error('fallback.secondary.missing_stamp', [
                'message_class' => $envelope->getMessage()::class,
            ]);
            $this->safePublishDeadLetter($envelope, $original);
            return;
        }

        $start = hrtime(true);
        try {
            $this->secondary->send($stamp->request);
            $duration = (hrtime(true) - $start) / 1e9;
            $this->metrics->recordDelivery('secondary', 'sent', $duration);  // ← explicit metric

            $this->logger->info('fallback.secondary_provider.success', [
                'contact_id'        => $stamp->request->contactId,
                'sequence_email_id' => $stamp->request->sequenceEmailId,
            ]);

        } catch (\Throwable $secondaryError) {
            $duration = (hrtime(true) - $start) / 1e9;
            $this->metrics->recordDelivery('secondary', 'failed', $duration); // ← explicit metric

            // Both providers failed — publish to dead-letter with full context.
            $this->safePublishDeadLetter($envelope, $original, $secondaryError);

            try {
                $this->alerts->critical(
                    'sequence.delivery.both_providers_failed',
                    [
                        'primary_error'   => $original->getMessage(),
                        'secondary_error' => $secondaryError->getMessage(),
                        'message_class'   => $envelope->getMessage()::class,
                    ]
                );
            } catch (\Throwable $alertError) {
                $this->logger->error('fallback.alert_failed', [
                    'error' => $alertError->getMessage(),
                ]);
            }
        }
    }

    private function handleServerError(Envelope $envelope, \Throwable $e): void
    {
        $this->safePublishDeadLetter($envelope, $e);

        try {
            $this->alerts->critical(
                'sequence.delivery.server_error',
                [
                    'message_class' => $envelope->getMessage()::class,
                    'error'         => $e->getMessage(),
                    'error_class'   => $e::class,
                ]
            );
        } catch (\Throwable $alertError) {
            $this->logger->error('fallback.alert_failed', [
                'error' => $alertError->getMessage(),
            ]);
        }
    }

    private function handleBadData(Envelope $envelope, \Throwable $e): void
    {
        $this->safePublishDeadLetter($envelope, $e);

        $this->logger->warning('sequence.delivery.bad_data', [
            'message_class' => $envelope->getMessage()::class,
            'error'         => $e->getMessage(),
            'error_class'   => $e::class,
        ]);
    }

    private function handleTerminal(Envelope $envelope, \Throwable $e): void
    {
        $msg = $envelope->getMessage();

        // Guard: only messages that explicitly carry a contactId are actionable.
        // Any message that reaches TERMINAL without a contactId is a programming
        // error — log and stop; do not dead-letter (it would create false alerts).
        if (!$msg instanceof HasContactId) {
            $this->logger->error('fallback.terminal.missing_contact_id', [
                'message_class' => $msg::class,
                'error'         => $e->getMessage(),
            ]);
            return;
        }

        $contactId = $msg->getContactId();

        try {
            if ($e instanceof HardBounceException) {
                $this->contacts->markHardBounced($contactId);
            } elseif ($e instanceof ContactGloballyUnsubscribedException) {
                $this->contacts->markGloballyUnsubscribed($contactId);
            }
        } catch (\Throwable $repoError) {
            // Repository failure must not mask the original terminal outcome.
            // Log the failure; the contact update will be retried on the next
            // callback or via a reconciliation job.
            $this->logger->error('fallback.terminal.repo_failed', [
                'contact_id' => $contactId,
                'error'      => $repoError->getMessage(),
            ]);
        }

        $this->logger->info('sequence.delivery.terminal', [
            'contact_id' => $contactId,
            'reason'     => $e::class,
        ]);

        // Intentionally no dead-letter:
        // an unsubscribed or bounced contact is an expected outcome, not an error.
    }

    private function handleThrottleExhausted(Envelope $envelope, \Throwable $e): void
    {
        $this->safePublishDeadLetter($envelope, $e);

        try {
            $this->alerts->warning('sequence.delivery.throttle_exhausted', [
                'message_class' => $envelope->getMessage()::class,
                'error'         => $e->getMessage(),
                'attempts'      => ErrorClass::THROTTLE->maxAttempts(),
            ]);
        } catch (\Throwable $alertError) {
            $this->logger->error('fallback.alert_failed', ['error' => $alertError->getMessage()]);
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Wraps DeadLetterPublisher::publish() in a try/catch so that a DLQ
     * infrastructure failure (RabbitMQ down, network blip) does not propagate
     * and accidentally prevent RetryMiddleware from throwing
     * UnrecoverableMessageHandlingException.
     */
    private function safePublishDeadLetter(
        Envelope $envelope,
        \Throwable $primaryError,
        ?\Throwable $secondaryError = null,
    ): void {
        try {
            $this->deadLetter->publish($envelope, $primaryError, $secondaryError);
        } catch (\Throwable $dlqError) {
            // DLQ publish failed — the message will be lost.
            // This is a last-resort log; an infrastructure alert should fire
            // separately from RabbitMQ / ELK monitoring.
            $this->logger->critical('fallback.dead_letter_publish_failed', [
                'message_class'  => $envelope->getMessage()::class,
                'primary_error'  => $primaryError->getMessage(),
                'dlq_error'      => $dlqError->getMessage(),
            ]);
        }
    }
}

<?php

namespace App\Infrastructure\Message\Middleware;

use App\Application\Service\FallbackChain;
use App\Domain\Policy\RetryPolicy;
use App\Domain\Service\ErrorClassifier;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;

final class RetryMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly RetryPolicy     $policy,
        private readonly ErrorClassifier $classifier,
        private readonly FallbackChain   $fallback,
        private readonly LoggerInterface $logger,
    ) {}

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        try {
            return $stack->next()->handle($envelope, $stack);

        } catch (\Throwable $e) {

            $attempt = $this->getAttempt($envelope);
            $class   = $this->classifier->classify($e);

            if ($this->policy->shouldRetry($class, $attempt)) {
                $delay = $this->policy->delaySeconds($class, $e, $attempt);

                /**
                 * RecoverableMessageHandlingException signals Messenger
                 * to requeue with delay (milliseconds).
                 * TelemetryMiddleware sitting outside this one
                 * will catch it and record the retry metric.
                 */
                throw new RecoverableMessageHandlingException(
                    message: $e->getMessage(),
                    previous: $e,
                    retryDelay: $delay * 1000
                );
            }

            /**
             * Not retryable or attempts exhausted.
             * FallbackChain decides what to do based on ErrorClass:
             *   TIMEOUT      → try secondary provider once
             *   SERVER_ERROR → dead-letter + alert
             *   BAD_DATA     → dead-letter + warning log
             *   TERMINAL     → unsubscribe contact, no dead-letter
             *   THROTTLE     → dead-letter (exhausted all attempts)
             */
            try {
                $this->fallback->handle($class, $envelope, $e);
            } catch (\Throwable $fallbackError) {
                $this->logger->critical('retry_middleware.fallback_failed', [
                    'fallback_error' => $fallbackError->getMessage(),
                    'original_error' => $e->getMessage(),
                ]);
            }

            throw new UnrecoverableMessageHandlingException(
                message:  $e->getMessage(),
                previous: $e
            );
        }
    }

    /**
     * Counts how many times this message has already been delivered.
     * First attempt = 1, first retry = 2, etc.
     */
    private function getAttempt(Envelope $envelope): int
    {
        return count($envelope->all(RedeliveryStamp::class)) + 1;
    }
}

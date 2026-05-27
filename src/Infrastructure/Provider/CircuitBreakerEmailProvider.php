<?php

namespace App\Infrastructure\Provider;

use App\Domain\Port\EmailProvider;
use App\Domain\Port\SendEmailRequest;
use App\Infrastructure\Exception\Provider\ProviderUnavailableException;
use App\Infrastructure\Service\CircuitBreaker;
use Psr\Log\LoggerInterface;

final class CircuitBreakerEmailProvider implements EmailProvider
{
    public function __construct(
        private readonly EmailProvider  $inner,           // primary (decorated)
        private readonly CircuitBreaker $circuitBreaker,
        private readonly string         $providerName,
        private readonly LoggerInterface $logger,
    ) {}

    public function send(SendEmailRequest $request): string
    {
        // If the breaker is open, we don't waste the timeout budget on a doomed call.
        // We throw a ProviderUnavailableException, which RetryMiddleware
        // classifies as SERVER_ERROR → FallbackChain → secondary.
        if ($this->circuitBreaker->isOpen($this->providerName)) {
            $this->logger->warning('circuit_breaker.call_blocked', [
                'provider' => $this->providerName,
            ]);

            throw new ProviderUnavailableException(
                statusCode: 503,
                message:    "Circuit breaker open for provider [{$this->providerName}]",
            );
        }

        return $this->inner->send($request);
    }
}

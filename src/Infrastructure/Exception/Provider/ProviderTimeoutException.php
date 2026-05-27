<?php

namespace App\Infrastructure\Exception\Provider;

/**
 * Thrown when the ESP connection times out (connect or read timeout).
 *
 * ErrorClassifier maps this to ErrorClass::TIMEOUT, which gets:
 *   - maxAttempts = 3
 *   - baseDelaySeconds = 10 + exponential backoff + random jitter
 *   - FallbackChain: try SecondaryEmailProvider once
 *
 * The provider implementation should wrap cURL CURLE_OPERATION_TIMEDOUT
 * and Guzzle ConnectException / RequestException with transfer-size check.
 */
final class ProviderTimeoutException extends \RuntimeException
{
    public function __construct(
        string $message = 'Provider request timed out',
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 408, $previous);
    }
}

<?php

namespace App\Domain\Service;

use App\Domain\Enum\ErrorClass;
use App\Domain\Exception\Sequence\ContactGloballyUnsubscribedException;
use App\Domain\Exception\Sequence\HardBounceException;
use App\Domain\Exception\Sequence\InvalidEmailAddressException;
use App\Domain\Exception\Sequence\InvalidSenderDomainException;
use App\Domain\Exception\Sequence\MissingVariableException;
use App\Domain\Exception\Sequence\TemplateRenderException;
use App\Infrastructure\Exception\DatabaseException;
use App\Infrastructure\Exception\Provider\ProviderNetworkException;
use App\Infrastructure\Exception\Provider\ProviderRateLimitException;
use App\Infrastructure\Exception\Provider\ProviderTimeoutException;
use App\Infrastructure\Exception\Provider\ProviderUnavailableException;

final class ErrorClassifier
{
    public function classify(\Throwable $e): ErrorClass
    {
        return match(true) {

            /**
             * TERMINAL — checked first, always wins.
             * Retrying a hard bounce or GDPR unsubscribe
             * would damage sender reputation and violate compliance.
             */
            $e instanceof ContactGloballyUnsubscribedException,
                $e instanceof HardBounceException
            => ErrorClass::TERMINAL,

            /**
             * BAD_DATA — data won't fix itself between retries.
             * Routing to dead-letter immediately saves retry budget
             * and surfaces the real problem faster.
             */
            $e instanceof InvalidEmailAddressException,
                $e instanceof InvalidSenderDomainException,
                $e instanceof TemplateRenderException,
                $e instanceof MissingVariableException
            => ErrorClass::BAD_DATA,

            /**
             * THROTTLE — provider explicitly asked us to slow down.
             * RetryPolicy will respect Retry-After header if present.
             */
            $e instanceof ProviderRateLimitException
            => ErrorClass::THROTTLE,

            /**
             * TIMEOUT — network/infrastructure transient failure.
             * Short base delay + jitter to avoid thundering herd.
             */
            $e instanceof ProviderTimeoutException,
                $e instanceof ProviderNetworkException
            => ErrorClass::TIMEOUT,

            /**
             * SERVER_ERROR — provider 5xx or database failure.
             * Longer base delay, more attempts than TIMEOUT.
             * Unknown exceptions also fall here — conservative default.
             */
            $e instanceof ProviderUnavailableException,
                $e instanceof DatabaseException
            => ErrorClass::SERVER_ERROR,

            default => ErrorClass::SERVER_ERROR,
        };
    }
}

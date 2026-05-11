<?php

namespace App\Domain\Port;

use App\Domain\Exception\Sequence\HardBounceException;
use App\Domain\Exception\Sequence\InvalidEmailAddressException;
use App\Domain\Exception\Sequence\InvalidSenderDomainException;
use App\Infrastructure\Exception\Provider\ProviderRateLimitException;
use App\Infrastructure\Exception\Provider\ProviderTimeoutException;
use App\Infrastructure\Exception\Provider\ProviderUnavailableException;

/**
 * Primary email-sending port.
 *
 * Implementations live in Infrastructure\Provider.
 * RetryMiddleware + FallbackChain wrap all exceptions thrown here:
 *
 *   HardBounceException           → ErrorClass::TERMINAL  → unsubscribe contact
 *   InvalidEmailAddressException  → ErrorClass::BAD_DATA  → dead-letter
 *   InvalidSenderDomainException  → ErrorClass::BAD_DATA  → dead-letter
 *   ProviderRateLimitException    → ErrorClass::THROTTLE  → retry with Retry-After
 *   ProviderTimeoutException      → ErrorClass::TIMEOUT   → retry + secondary fallback
 *   ProviderUnavailableException  → ErrorClass::SERVER_ERROR → retry + dead-letter + alert
 *
 * @throws HardBounceException
 * @throws InvalidEmailAddressException
 * @throws InvalidSenderDomainException
 * @throws ProviderRateLimitException
 * @throws ProviderTimeoutException
 * @throws ProviderUnavailableException
 */
interface EmailProvider
{
    /**
     * Delivers the email and returns the provider-assigned message ID.
     *
     * The returned ID is stored as provider_message_id in sequence_email_sent_log
     * and used as the correlation key for every subsequent callback
     * (open, click, bounce, unsubscribe) in EspCallbackHandler.
     */
    public function send(SendEmailRequest $request): string;
}

<?php

namespace App\Infrastructure\Provider;

use App\Domain\Port\SendEmailRequest;
use App\Infrastructure\Exception\Provider\ProviderRateLimitException;
use App\Infrastructure\Exception\Provider\ProviderTimeoutException;
use App\Infrastructure\Exception\Provider\ProviderUnavailableException;

/**
 * Fallback email provider — used by FallbackChain::trySecondaryProvider()
 * when the primary provider exhausts ErrorClass::TIMEOUT retries.
 *
 * Contract differences from primary EmailProvider:
 *  - No return value: FallbackChain does not correlate secondary sends
 *    back to a providerMessageId (the primary send already failed, so
 *    there is no sent-log row to update).
 *  - Called exactly once: no retry loop around the secondary. If it fails,
 *    FallbackChain publishes to dead-letter with both errors and fires a
 *    critical alert.
 *
 * NOTE: FallbackChain currently passes $envelope->getMessage() (a raw
 * Messenger message object). To use SendEmailRequest here, the
 * ScheduleDeliveryMessage handler must hydrate and attach the DTO as a stamp,
 * or FallbackChain must be refactored to receive a pre-built SendEmailRequest.
 * The interface uses SendEmailRequest as the clean contract; adapt the
 * FallbackChain call-site accordingly.
 *
 * @throws ProviderTimeoutException
 * @throws ProviderRateLimitException
 * @throws ProviderUnavailableException
 */
interface SecondaryEmailProvider
{
    public function send(SendEmailRequest $request): void;
}

<?php

namespace App\Domain\Port;

/**
 * Immutable DTO carrying everything the email provider needs to deliver one message.
 *
 * Built by the ScheduleDeliveryMessage handler after it loads
 * SequenceEmail + Contact from SchedulingDataQuery.
 *
 * contactId / sequenceEmailId are kept for correlation:
 * the provider implementation writes them into the sent-log and returns
 * the providerMessageId so that EspCallbackHandler can correlate callbacks.
 */
final class SendEmailRequest
{
    public function __construct(
        public readonly int     $sequenceEmailId,
        public readonly int     $contactId,
        public readonly string  $toEmail,
        public readonly string  $subject,
        public readonly string  $content,
        public readonly string  $senderEmail,
        public readonly ?string $senderName   = null,
        public readonly ?string $replyTo      = null,
        public readonly string  $providerName = 'primary',
    ) {}
}

<?php

namespace App\Infrastructure\Message\Contract;

/**
 * Marker interface for Messenger messages that carry a contactId.
 *
 * FallbackChain::handleTerminal() accesses contactId to update the contact record
 * (mark as hard-bounced or globally unsubscribed). Without this interface the
 * method relied on a duck-typing convention — every message class happened to
 * have a public $contactId property, but nothing enforced it.
 *
 * Implementing classes:
 *   - ScheduleDeliveryMessage
 *   - RescheduleDeliveryMessage
 *   - UnsubscribeContactMessage
 *   - CancelDeliveryMessage
 *
 * FallbackChain usage after the fix:
 *
 *   $msg = $envelope->getMessage();
 *   if (!$msg instanceof HasContactId) {
 *       $this->logger->error('fallback.terminal.missing_contact_id', [
 *           'message_class' => $msg::class,
 *       ]);
 *       return;
 *   }
 *   $this->contacts->markHardBounced($msg->getContactId());
 */
interface HasContactId
{
    public function getContactId(): int;
}

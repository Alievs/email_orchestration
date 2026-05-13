<?php

namespace App\Infrastructure\Message\Dlq;

use Symfony\Component\Messenger\Envelope;

final class RabbitMqDeadLetterPublisher implements DeadLetterPublisher
{
    public function __construct(
        private readonly AmqpChannel $channel,
        private readonly string      $exchange = 'sequence_delivery_dead',
    ) {}
    // publish to dead exchange
    public function publish(Envelope $envelope, \Throwable $primaryError, ?\Throwable $secondaryError = null): void
    {
        $body = json_encode([
            'message_class' => $envelope->getMessage()::class,
            'primary_error' => $primaryError->getMessage(),
            'secondary_error' => $secondaryError?->getMessage(),
            'occurred_at' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
        ], JSON_THROW_ON_ERROR);

    }
}

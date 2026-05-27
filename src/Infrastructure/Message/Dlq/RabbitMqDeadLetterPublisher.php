<?php

namespace App\Infrastructure\Message\Dlq;

use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\TransportInterface;

final class RabbitMqDeadLetterPublisher implements DeadLetterPublisher
{
    public function __construct(
        private readonly TransportInterface $deadLetterTransport,
    ) {}

    public function publish(
        Envelope $envelope,
        \Throwable $primaryError,
        ?\Throwable $secondaryError = null,
    ): void {
        $this->deadLetterTransport->send(
            $envelope->with(
                new \App\Infrastructure\Message\Stamp\DeadLetterStamp(
                    primaryError:   $primaryError->getMessage(),
                    primaryClass:   $primaryError::class,
                    secondaryError: $secondaryError?->getMessage(),
                    occurredAt:     new \DateTimeImmutable(),
                )
            )
        );
    }
}
